import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

/**
 * Ztrack Energy — k6 200–500 Concurrent Users Load & Stress Benchmark
 *
 * Usage:
 *   k6 run --env BASE_URL=https://api.ztrackenergy.com tests/stress/k6_load_test.js
 *   k6 run --env BASE_URL=http://127.0.0.1:8085 --env MAX_VUS=500 tests/stress/k6_load_test.js
 */

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8085').replace(/\/+$/, '');
const MAX_VUS = Number(__ENV.MAX_VUS || 500);

const serverErrors = new Rate('server_5xx_errors');
const publicInquiryTrend = new Trend('route_public_inquiry_ms', true);
const adminOverviewTrend = new Trend('route_admin_overview_ms', true);
const telesalesLeadsTrend = new Trend('route_telesales_leads_ms', true);
const installerProjectsTrend = new Trend('route_installer_projects_ms', true);
const installerInventoryTrend = new Trend('route_installer_inventory_ms', true);

export const options = {
  stages: [
    { duration: '15s', target: Math.min(200, MAX_VUS) }, // Warm-up to 200 concurrent users
    { duration: '25s', target: Math.min(200, MAX_VUS) }, // Sustained 200 concurrent users
    { duration: '20s', target: MAX_VUS },                // Spike to 500 concurrent users
    { duration: '35s', target: MAX_VUS },                // Sustained 500 concurrent users
    { duration: '15s', target: 0 },                      // Graceful ramp-down
  ],
  thresholds: {
    http_req_duration: ['p(95)<1000', 'p(99)<2000'],
    server_5xx_errors: ['rate<0.01'],
  },
};

function loginUser(email, password) {
  const res = http.post(
    `${BASE_URL}/api/login`,
    JSON.stringify({ email, password }),
    { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } }
  );
  if (res.status !== 200) {
    throw new Error(`Setup login failed for ${email}: HTTP ${res.status}`);
  }
  const body = res.json();
  return body?.data?.token || body?.token;
}

export function setup() {
  const adminToken = __ENV.ADMIN_TOKEN || loginUser(
    __ENV.ADMIN_EMAIL || 'admin@ztrackenergy.com',
    __ENV.ADMIN_PASSWORD || 'Admin@12345'
  );
  const telesalesToken = __ENV.TELESALES_TOKEN || loginUser(
    __ENV.TELESALES_EMAIL || 'telesales@ztrackenergy.com',
    __ENV.TELESALES_PASSWORD || 'Ztrack@123'
  );
  const installerToken = __ENV.INSTALLER_TOKEN || loginUser(
    __ENV.INSTALLER_EMAIL || 'installer@ztrackenergy.com',
    __ENV.INSTALLER_PASSWORD || 'Ztrack@123'
  );

  // Discover an active installer project + solar_panel inventory SKU for write path
  let projectId = Number(__ENV.TEST_PROJECT_ID || 0);
  let inventoryItemId = Number(__ENV.TEST_INVENTORY_ITEM_ID || 0);

  if (!projectId) {
    const pRes = http.get(`${BASE_URL}/api/installer/projects?per_page=1`, {
      headers: { Authorization: `Bearer ${installerToken}`, Accept: 'application/json' },
    });
    if (pRes.status === 200) {
      const firstProj = pRes.json()?.data?.projects?.data?.[0];
      if (firstProj?.id) {
        projectId = Number(firstProj.id);
      }
    }
  }

  if (projectId && !inventoryItemId) {
    const dRes = http.get(`${BASE_URL}/api/installer/projects/${projectId}`, {
      headers: { Authorization: `Bearer ${installerToken}`, Accept: 'application/json' },
    });
    if (dRes.status === 200) {
      const skus = dRes.json()?.data?.available_inventory_skus || [];
      if (skus.length > 0) {
        inventoryItemId = Number(skus[0].id);
      }
    }
  }

  return { adminToken, telesalesToken, installerToken, projectId, inventoryItemId };
}

function vuIp(vu) {
  const third = Math.floor((vu - 1) / 250) + 1;
  const fourth = ((vu - 1) % 250) + 1;
  return `198.51.${third}.${fourth}`;
}

export default function (data) {
  const roll = Math.random();
  const forwardedIp = vuIp(__VU);

  if (roll < 0.15) {
    // 1. Public Inquiry Write (15%)
    const uniquePhone = `9${String((__VU * 100000 + __ITER) % 900000000 + 100000000).slice(0, 9)}`;
    const res = http.post(
      `${BASE_URL}/api/public/inquiry`,
      JSON.stringify({
        consumer_name: `Load Test User ${__VU}-${__ITER}`,
        phone: uniquePhone,
        address: 'Sector 62, Noida',
        pincode: '201301',
        capacity_kw: __ITER % 2 === 0 ? 3.0 : 5.0,
        connection_type: 'residential',
      }),
      {
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Forwarded-For': forwardedIp,
        },
      }
    );
    publicInquiryTrend.add(res.timings.duration);
    serverErrors.add(res.status >= 500);
    check(res, { 'public inquiry 201 or 429': (r) => r.status === 201 || r.status === 429 });
  } else if (roll < 0.40) {
    // 2. Admin Overview Read (25%)
    const res = http.get(`${BASE_URL}/api/admin/overview`, {
      headers: {
        Authorization: `Bearer ${data.adminToken}`,
        Accept: 'application/json',
        'X-Forwarded-For': forwardedIp,
      },
    });
    adminOverviewTrend.add(res.timings.duration);
    serverErrors.add(res.status >= 500);
    check(res, { 'admin overview 200 or 429': (r) => r.status === 200 || r.status === 429 });
  } else if (roll < 0.65) {
    // 3. Tele-Sales Leads Read (25%)
    const res = http.get(`${BASE_URL}/api/telesales/leads?per_page=25`, {
      headers: {
        Authorization: `Bearer ${data.telesalesToken}`,
        Accept: 'application/json',
        'X-Forwarded-For': forwardedIp,
      },
    });
    telesalesLeadsTrend.add(res.timings.duration);
    serverErrors.add(res.status >= 500);
    check(res, { 'telesales leads 200 or 429': (r) => r.status === 200 || r.status === 429 });
  } else if (roll < 0.85 || !data.projectId || !data.inventoryItemId) {
    // 4. Installer Projects Read (20%)
    const res = http.get(`${BASE_URL}/api/installer/projects?per_page=25`, {
      headers: {
        Authorization: `Bearer ${data.installerToken}`,
        Accept: 'application/json',
        'X-Forwarded-For': forwardedIp,
      },
    });
    installerProjectsTrend.add(res.timings.duration);
    serverErrors.add(res.status >= 500);
    check(res, { 'installer projects 200 or 429': (r) => r.status === 200 || r.status === 429 });
  } else {
    // 5. Installer Inventory Quantities Write (15%)
    const res = http.post(
      `${BASE_URL}/api/installer/projects/${data.projectId}/inventory-quantities`,
      JSON.stringify({
        items: [{ inventory_item_id: data.inventoryItemId, quantity_used: 1 }],
      }),
      {
        headers: {
          Authorization: `Bearer ${data.installerToken}`,
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Forwarded-For': forwardedIp,
        },
      }
    );
    installerInventoryTrend.add(res.timings.duration);
    serverErrors.add(res.status >= 500);
    check(res, {
      'installer inventory 201, 422, or 429': (r) =>
        r.status === 201 || r.status === 422 || r.status === 429,
    });
  }

  sleep(0.2);
}

export function handleSummary(data) {
  const dur = data.metrics.http_req_duration?.values || {};
  const reqs = data.metrics.http_reqs?.values || {};
  const err5xx = data.metrics.server_5xx_errors?.values || {};

  const report = [
    '============================================================',
    'ZTRACK ENERGY — K6 STRESS & LOAD BENCHMARK REPORT',
    '============================================================',
    `Total Requests : ${reqs.count || 0}`,
    `Throughput     : ${(reqs.rate || 0).toFixed(2)} req/s`,
    `5xx Error Rate : ${((err5xx.rate || 0) * 100).toFixed(3)}%`,
    `Latency p50    : ${(dur.med || 0).toFixed(2)} ms`,
    `Latency p95    : ${(dur['p(95)'] || 0).toFixed(2)} ms`,
    `Latency p99    : ${(dur['p(99)'] || 0).toFixed(2)} ms`,
    '============================================================',
  ].join('\n');

  return {
    stdout: `${report}\n`,
    'tests/stress/k6_summary.json': JSON.stringify(data, null, 2),
  };
}
