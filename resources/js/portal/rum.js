/**
 * Lightweight Real-User Monitoring (Web Vitals: LCP, INP, CLS).
 * Initialized asynchronously after window load so it never blocks FCP.
 */
let rumInitialized = false;

export function initWebVitalsRum() {
    if (rumInitialized || typeof window === 'undefined' || typeof PerformanceObserver === 'undefined') {
        return;
    }
    rumInitialized = true;

    const metrics = {
        lcp_ms: null,
        inp_ms: 0,
        cls: 0,
    };
    let clsValue = 0;
    let sent = false;

    const observe = (type, opts, handler) => {
        try {
            if (!PerformanceObserver.supportedEntryTypes?.includes(type)) return;
            const observer = new PerformanceObserver((list) => {
                for (const entry of list.getEntries()) {
                    handler(entry);
                }
            });
            observer.observe({ type, ...opts });
        } catch (_) {
            // Unsupported entry type or headless restriction
        }
    };

    observe('largest-contentful-paint', { buffered: true }, (entry) => {
        const val = entry.renderTime || entry.loadTime || entry.startTime;
        if (Number.isFinite(val)) {
            metrics.lcp_ms = Math.round(val);
        }
    });

    observe('layout-shift', { buffered: true }, (entry) => {
        if (!entry.hadRecentInput && Number.isFinite(entry.value)) {
            clsValue += entry.value;
            metrics.cls = Number(clsValue.toFixed(4));
        }
    });

    observe('event', { buffered: true, durationThreshold: 16 }, (entry) => {
        if (Number.isFinite(entry.duration)) {
            const d = Math.round(entry.duration);
            if (d > metrics.inp_ms) {
                metrics.inp_ms = d;
            }
        }
    });

    observe('first-input', { buffered: true }, (entry) => {
        const delay = entry.processingStart ? Math.round(entry.processingStart - entry.startTime) : Math.round(entry.duration || 0);
        if (Number.isFinite(delay) && delay > metrics.inp_ms) {
            metrics.inp_ms = delay;
        }
    });

    const flush = () => {
        if (sent) return;
        if (metrics.lcp_ms === null && metrics.inp_ms === 0 && metrics.cls === 0) return;
        sent = true;

        const payload = JSON.stringify({
            path: window.location.pathname.slice(0, 255),
            lcp_ms: metrics.lcp_ms,
            inp_ms: metrics.inp_ms,
            cls: metrics.cls,
            effective_type: navigator.connection?.effectiveType || null,
            device_memory: navigator.deviceMemory || null,
        });

        try {
            if (navigator.sendBeacon) {
                navigator.sendBeacon('/api/telemetry/vitals', new Blob([payload], { type: 'application/json' }));
            } else {
                fetch('/api/telemetry/vitals', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: payload,
                    keepalive: true,
                }).catch(() => {});
            }
        } catch (_) {
            // Non-blocking RUM failure must never impact UX
        }
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') flush();
    });
    window.addEventListener('pagehide', flush);
}

export function scheduleWebVitalsRum() {
    if (typeof window === 'undefined') return;
    const run = () => {
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(() => initWebVitalsRum(), { timeout: 2500 });
        } else {
            setTimeout(initWebVitalsRum, 150);
        }
    };
    if (document.readyState === 'complete') {
        run();
    } else {
        window.addEventListener('load', run, { once: true });
    }
}
