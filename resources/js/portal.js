import Alpine from 'alpinejs';

function readPortalConfig() {
    const el = document.getElementById('ztrack-portal-root');
    if (!el || !el.dataset.portalConfig) {
        return {};
    }
    try {
        return JSON.parse(el.dataset.portalConfig);
    } catch (_) {
        return {};
    }
}

Alpine.data('ztrackPortal', (overrideConfig = null) => {
    const cfg = overrideConfig && typeof overrideConfig === 'object' ? overrideConfig : readPortalConfig();
    const role = cfg.role || '';
    const defaultTab = cfg.defaultTab || '';
    const focusLeadId = cfg.focusLeadId ?? null;
    const focusProjectId = cfg.focusProjectId ?? null;
    const isSupervisor = Boolean(cfg.isSupervisor);
    const currentUserId = cfg.currentUserId ?? null;
    const userRole = cfg.userRole || null;
    const initialCounts = (cfg.sidebarCounts && typeof cfg.sidebarCounts === 'object') ? cfg.sidebarCounts : {};
    const resolvedUserRole = userRole || role;
    const portalSections = new Set([
        'admin_kpis', 'admin_employees', 'admin_inventory', 'admin_leads', 'admin_website_data', 'admin_projects',
        'admin_quotations', 'admin_kyc', 'admin_subsidies', 'admin_complaints', 'admin_audit', 'admin_forms',
        'telesales_website_data', 'telesales_leads', 'telesales_followups', 'sales_visits', 'sales_followups',
        'manager_projects', 'manager_complaints', 'doc_incoming', 'subsidy_queue', 'collection_queue', 'installer_notice'
    ]);
    const roleFallbackTab = {
        super_admin: 'admin_kpis',
        admin: 'admin_kpis',
        tele_sales: 'telesales_leads',
        sales_executive: 'sales_visits',
        manager: 'manager_projects',
        documentator: 'doc_incoming',
        subsidy_team: 'subsidy_queue'
    }[resolvedUserRole] || {
        super_admin: 'admin_kpis',
        admin: 'admin_kpis',
        tele_sales: 'telesales_leads',
        sales_executive: 'sales_visits',
        manager: 'manager_projects',
        documentator: 'doc_incoming',
        subsidy_team: 'subsidy_queue'
    }[role] || 'installer_notice';
    const resolvedTab = portalSections.has(defaultTab) ? defaultTab : roleFallbackTab;
    const initialTsSubTab = ['current', 'new', 'follow_up', 'reverted_follow_up', 'visit_assigned', 'converted', 'all'].includes(defaultTab)
        ? defaultTab
        : 'current';

    return {
        role: role,
        userRole: resolvedUserRole,
        isSupervisor: Boolean(isSupervisor),
        currentUserId: currentUserId ? Number(currentUserId) : null,
        mobileMenuOpen: false,
        tab: resolvedTab,
        focusLeadId: focusLeadId,
        focusProjectId: focusProjectId,
        toast: { show: false, message: '', type: 'success' },
        supervisorMembers: [],
        supervisorAssignSelections: {},
        supervisorVisitDates: {},
        supervisorVisitTimes: {},
        supervisorAssigningKey: '',
        forwardingLeadId: null,

        // Admin & Super Admin State
        kpis: null,
        occupancy: { sales_executives: [], installers: [], date: '' },
        employees: [],
        empForm: { name: '', email: '', phone: '', password: '', role: 'employee', sub_role: 'sales_executive', is_supervisor: false, pincodes_csv: '201301,110001', max_daily_visits: 5, pin_code: '' },
        empFormSaving: false,
        empFormError: '',
        empFormErrors: {},
        editEmpModal: { open: false, saving: false, error: '', errors: {}, id: null, name: '', email: '', phone: '', password: '', role: 'employee', sub_role: 'sales_executive', is_supervisor: false, is_active: true, pincodes_csv: '', max_daily_visits: 5, pin_code: '', clear_pin: false },
        inventory: [],
        lowStockAlerts: [],
        invTransactions: [],
        invForm: { sku: '', item_name: '', category: 'solar_panel', panel_capacity_wp: 550, make_model: '', available_quantity: 20, low_stock_threshold: 10 },
        resupplyModal: { open: false, item: null, resupply_quantity: 10, supplier_invoice_no: '', remarks: '' },
        adminLeads: [],
        leadBucket: 'current',
        adminLeadFilters: { status: '', pincode: '' },
        adminWebsiteLeads: [],
        adminWebsiteAgents: [],
        adminWebsiteCounts: { total: 0, unclaimed: 0, occupied: 0, filtered_total: 0, showing_total: 0, ...(initialCounts.adminWebsiteCounts || {}) },
        adminWebsiteFilters: { occupancy: 'all', tele_sales_id: '', date_from: '', date_to: '', pincode: '', search: '', from: '', to: '' },
        adminWebsiteExporting: false,
        adminProjects: [],
        assignProjectModal: { open: false, project: null, tele_sales_id: '', sales_executive_id: '', manager_id: '', installer_id: '', documentator_id: '', subsidy_team_id: '', collection_team_id: '' },
        projectDetailModal: { open: false, loading: false, project: null, media: null, perms: {} },
        projectBucket: 'upcoming',
        adminProjectFilters: { status: '', search: '' },
        serialLookup: { query: '', loading: false, error: '', result: null },
        quotations: [],
        kycVault: [],
        subsidyProjects: [],
        auditLogs: [],
        formDefinitions: [],
        newFormDef: { form_name: 'site_assessment_form', field_key: '', field_label: '', field_type: 'text', is_required: false },

        // Pagination metadata + active query filters per section
        pagination: {
            employees: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            inventory: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            invTransactions: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminLeads: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminWebsiteData: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            quotations: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            kycVault: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            subsidyProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            auditLogs: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsWebsiteData: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsLeads: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsFollowUps: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            seVisits: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            seFollowUps: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            managerProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            complaints: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            docProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            subProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            collectionProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
        },
        seFilters: { pincode: '', date: '' },

        // Tele-Sales State
        tsTab: initialTsSubTab,
        tsLeads: [],
        tsWebsiteLeads: [],
        tsWebsiteCounts: { total: 0, unclaimed: 0, occupied: 0, my_claimed: 0, ...(initialCounts.tsWebsiteCounts || {}) },
        tsWebsiteFilters: { occupancy: 'all', pincode: '', search: '' },
        claimingWebsiteLeadId: null,
        selectedTsWebsiteLeadIds: [],
        tsWebsiteBulkMemberId: '',
        tsWebsiteBulkAssigning: false,
        tsBulkAssignedLabels: {},
        tsFollowUps: [],
        tsCounts: { current: 0, follow_up: 0, visit_assigned: 0, converted: 0, ...(initialCounts.tsCounts || {}) },
        tsDetailModal: { open: false, loading: false, lead: null, perms: {} },
        tsForwardModal: {
            open: false, submitting: false, error: '', lead: null,
            scheduled_visit_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
            scheduled_visit_time: '11:00'
        },
        tsFollowUpModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        tsFilters: { pincode: '', search: '', status: '' },
        tsExcelModal: { open: false, uploading: false, error: '', result: null, fileName: '' },
        directLeadModal: {
            open: false, submitting: false, error: '', errors: {},
            consumer_name: '', phone: '', address: '', city: '', state: 'Delhi', pincode: '',
            whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'residential',
            system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
        },
        quoteModal: {
            open: false, submitting: false, error: '', lead: null,
            capacity: '', panel_capacity_wp: 550, no_of_modules: 6, inverter_capacity: '3 kW',
            rate: 55000, state: 'Delhi', installation_charge: 0, other_charge: 0,
            statesubsidy: 'Yes', centralsubsidy: 'Yes', tataKit: 'No', result: null
        },

        // Sales Exec State
        seVisitsGrouped: [],
        seFollowUpLeads: [],
        seCounts: { assigned: 0, follow_up: 0, ...(initialCounts.seCounts || {}) },
        seVisitPage: { active: false, loading: false, submitting: false, visit: null, has_site_assessment: false, has_vendor_agreement: false, perms: {} },
        assessmentFormDefs: [],

        // Operations Manager State
        managerTab: 'pending',
        managerFilters: { search: '', pincode: '' },
        managerCounts: { pending: 0, ongoing: 0, dispatched: 0, all: 0, ...(initialCounts.managerCounts || {}) },
        complaintCounts: { open: 0, active: 0, all: 0, ...(initialCounts.complaintCounts || {}) },
        complaints: [],
        complaintFilters: { status: '', search: '' },
        complaintEdits: {},
        complaintInstallerSelections: {},
        complaintBusyId: '',
        managerProjects: [],
        managerDetailPage: { active: false, loading: false, issuing: false, dispatching: false, data: null },
        managerInventoryRows: [{ inventory_item_id: '', quantity_used: 1 }],
        managerAvailableInstallers: [],
        managerSelectedInstallerId: '',
        managerDispatchRemarks: '',
        managerQuickInstallerSelections: {},
        managerQuickAssigningId: null,
        hoveredInstallerId: null,
        selfieModal: { open: false, lead: null, latitude: '28.5355', longitude: '77.3910' },
        revertModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        installModal: {
            open: false, lead: null,
            latitude: '28.5355', longitude: '77.3910',
            site_consumer_name: '', site_phone: '', site_address: '', site_connection_type: 'residential',
            date_of_dev_done: new Date().toISOString().slice(0,10),
            client_name: '', ca_number: '', state_name: 'Delhi', location: '',
            roof_type: 'rcc_flat', no_of_floors: 1, project_capacity: 3, no_of_modules: 6, module_wp: 550,
            inverter_capacity: '3 kW', inverter_make: 'Sungrow', module_make: 'Tata Power Solar',
            rcc_slab_thickness: '', ac_cable_length: '', dc_cable_length: '', conduit_length: '',
            earthing_cable_length: '', existing_battery_dg: '', la_cable_length: '',
            metallic_shed_tilt: '', shed_structure_type: '', shed_tilt_direction: '',
            structure_type_rcc: '', overhang_possibility: '', structure_height: '',
            solar_consultant: '', project_coordinator: '', remark_details: '',
            custom_fields: {}
        },

        // Documentator, Subsidy & Collection State
        docCounts: { active: 0, ...(initialCounts.docCounts || {}) },
        docProjects: [],
        docDetailPage: { active: false, loading: false, uploading: false, forwarding: false, project: null, perms: {}, compiledFileName: '', compiledFileSize: '' },
        subsidyCounts: { active: 0, ...(initialCounts.subsidyCounts || {}) },
        subProjects: [],
        subEdits: {},
        collectionCounts: { active: 0, ...(initialCounts.collectionCounts || {}) },
        collectionProjects: [],

        // Unified Inline Edit State & Async Coordination State
        editState: { kind: null, title: '', endpoint: '', method: 'PUT', fields: [], values: {}, files: {}, saving: false, after: null },
        pulsedKey: '',
        _pulseTimer: null,
        expandedCards: {},
        inlineFollowUp: { key: '', lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '', saving: false, isSalesExec: false },
        inlineAssignKey: '',
        expandedProofStages: { stage1: true, stage2: false, stage3: false, stage4: false, stage5: true },
        sectionLoading: {},
        _inFlightGets: new Map(),
        _inFlightMutations: new Set(),
        _abortControllers: new Map(),
        _loadedSections: new Set(),

        applySidebarCounts(counts) {
            if (!counts || typeof counts !== 'object') return;
            if (counts.adminWebsiteCounts) this.adminWebsiteCounts = { ...this.adminWebsiteCounts, ...counts.adminWebsiteCounts };
            if (counts.tsWebsiteCounts) this.tsWebsiteCounts = { ...this.tsWebsiteCounts, ...counts.tsWebsiteCounts };
            if (counts.tsCounts) this.tsCounts = { ...this.tsCounts, ...counts.tsCounts };
            if (counts.seCounts) this.seCounts = { ...this.seCounts, ...counts.seCounts };
            if (counts.managerCounts) this.managerCounts = { ...this.managerCounts, ...counts.managerCounts };
            if (counts.complaintCounts) this.complaintCounts = { ...this.complaintCounts, ...counts.complaintCounts };
            if (counts.docCounts) this.docCounts = { ...this.docCounts, ...counts.docCounts };
            if (counts.subsidyCounts) this.subsidyCounts = { ...this.subsidyCounts, ...counts.subsidyCounts };
            if (counts.collectionCounts) this.collectionCounts = { ...this.collectionCounts, ...counts.collectionCounts };
        },
        triggerConfirmPulse(key) {
            if (!key) return;
            if (this._pulseTimer) clearTimeout(this._pulseTimer);
            this.pulsedKey = '';
            const fire = () => {
                this.pulsedKey = key;
                this._pulseTimer = setTimeout(() => {
                    if (this.pulsedKey === key) this.pulsedKey = '';
                }, 260);
            };
            if (typeof requestAnimationFrame === 'function') {
                requestAnimationFrame(fire);
            } else {
                setTimeout(fire, 16);
            }
        },
        toggleCardExpand(key) {
            this.expandedCards = { ...this.expandedCards, [key]: !this.expandedCards[key] };
        },
        isCardExpanded(key) {
            return Boolean(this.expandedCards?.[key]);
        },
        toggleProofStage(key) {
            this.expandedProofStages = { ...this.expandedProofStages, [key]: !this.expandedProofStages[key] };
        },
        isProofStageExpanded(key) {
            return Boolean(this.expandedProofStages?.[key]);
        },
        toggleInlineAssign(key) {
            this.inlineAssignKey = this.inlineAssignKey === key ? '' : key;
        },
        openInlineFollowUp(key, lead, isSalesExec = false) {
            if (this.inlineFollowUp.key === key) {
                this.cancelInlineFollowUp();
                return;
            }
            const daysAhead = isSalesExec ? 2 : 1;
            this.inlineFollowUp = {
                key,
                lead,
                callback_date: new Date(Date.now() + daysAhead * 86400000).toISOString().slice(0, 10),
                reason: 'need_time',
                remarks: '',
                saving: false,
                isSalesExec,
            };
        },
        cancelInlineFollowUp() {
            this.inlineFollowUp = {
                key: '',
                lead: null,
                callback_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
                reason: 'need_time',
                remarks: '',
                saving: false,
                isSalesExec: false,
            };
        },
        async submitInlineFollowUp() {
            const m = this.inlineFollowUp;
            if (!m.lead?.id || m.saving) return;
            m.saving = true;
            try {
                if (m.isSalesExec) {
                    this.revertModal = {
                        open: false,
                        lead: m.lead,
                        callback_date: m.callback_date,
                        reason: m.reason,
                        remarks: m.remarks || 'Follow up requested',
                    };
                    await this.submitRevert();
                } else {
                    this.tsFollowUpModal = {
                        open: false,
                        lead: m.lead,
                        callback_date: m.callback_date,
                        reason: m.reason,
                        remarks: m.remarks || 'Follow-up logged by Tele-Sales',
                    };
                    await this.submitTsFollowUp();
                }
                this.triggerConfirmPulse('followup_' + m.lead.id);
                this.cancelInlineFollowUp();
            } finally {
                this.inlineFollowUp.saving = false;
            }
        },
        hasActiveInlineFocus() {
            return Boolean(this.editState?.kind || this.inlineFollowUp?.key || this.inlineAssignKey);
        },
        isFocusedCard(keys = []) {
            const list = Array.isArray(keys) ? keys : [keys];
            return list.some((k) => k && (this.editState?.kind === k || this.inlineFollowUp?.key === k || this.inlineAssignKey === k));
        },
        installerProofStageGroups(proofs = [], media = {}) {
            const defs = [
                { key: 'stage1', title: '1. Mounting & Clamps', total: 4, codes: ['clamp_tightness', 'mc4_connector_panel', 'structure_earthing', 'panel_to_panel_earthing'] },
                { key: 'stage2', title: '2. Inverter & Clearance', total: 5, codes: ['inverter_mc4_tightness', 'inverter_make_type', 'inverter_with_acdb_dcdb', 'inverter_earthing', 'inverter_serial_photo'] },
                { key: 'stage3', title: '3. Earthing & Lightning Arrestor', total: 5, codes: ['earthing_pit_photo', 'earthing_pit_connection', 'la_earthing_connection', 'la_with_solar_modules', 'wire_to_earthing_pit'] },
                { key: 'stage4', title: '4. ACDB/DCDB & Logger', total: 5, codes: ['acdb_termination', 'acdb_spd_earthing', 'data_logger_photo', 'data_logger_serial_photo', 'dcdb_spd_earthing'] },
                { key: 'stage5', title: '5. 60s Wiring Video', total: 1, codes: [], includeVideo: true },
            ];
            const byCode = {};
            for (const pr of (proofs || [])) {
                if (pr?.proof_code) byCode[pr.proof_code] = pr;
            }
            const hasVideo = Boolean(media?.wiring_video_r2_url);
            return defs.map((d) => {
                const items = d.codes.map(c => byCode[c]).filter(Boolean);
                const done = items.length + (d.includeVideo && hasVideo ? 1 : 0);
                return { ...d, items, done, hasVideo };
            });
        },

        setSectionLoading(key, val) {
            this.sectionLoading = { ...this.sectionLoading, [key]: Boolean(val) };
        },
        isSectionLoading(key) {
            return Boolean(this.sectionLoading?.[key]);
        },
        employeesForRole(subRole) {
            return (this.employees || []).filter(e => e.sub_role === subRole && e.is_active !== false);
        },

        isPortalAdmin() {
            return this.userRole === 'admin'
                || this.userRole === 'super_admin'
                || this.role === 'admin'
                || this.role === 'super_admin';
        },

        canAssignDepartmentMembers() {
            return this.isSupervisor || this.isPortalAdmin();
        },

        canBeSupervisor(subRole) {
            return ['tele_sales', 'sales_executive', 'documentator', 'subsidy_team', 'collection_team'].includes(subRole);
        },

        isEditing(kind) {
            return this.editState.kind === kind;
        },

        cancelEdit() {
            this.editState = { kind: null, title: '', endpoint: '', method: 'PUT', fields: [], values: {}, files: {}, saving: false, after: null };
        },

        startEdit(kind, endpoint, fields, record = {}, after = null, method = 'PUT', title = 'Edit Details') {
            const values = {};
            const source = record || {};
            for (const f of fields) {
                if (f.type === 'file') continue;
                let raw = source[f.key];
                if (raw === undefined || raw === null) raw = f.default ?? '';
                if (f.type === 'date' && raw) {
                    raw = String(raw).slice(0, 10);
                } else if (f.type === 'datetime-local' && raw) {
                    raw = String(raw).replace(' ', 'T').slice(0, 16);
                }
                values[f.key] = raw;
            }
            this.editState = { kind, title, endpoint, method, fields, values, files: {}, saving: false, after };
        },

        async saveEdit() {
            if (this.editState.saving) return;
            const st = this.editState;
            st.saving = true;
            try {
                let res;
                if (st.method === 'POST') {
                    const fd = new FormData();
                    let fileCount = 0;
                    for (const [k, file] of Object.entries(st.files || {})) {
                        if (file) {
                            fd.append(k, file);
                            fileCount++;
                        }
                    }
                    if (fileCount === 0) {
                        this.notify('Please select at least one file to upload.', 'error');
                        return;
                    }
                    for (const [k, val] of Object.entries(st.values || {})) {
                        if (val !== undefined && val !== null && String(val).trim() !== '') {
                            fd.append(k, String(val));
                        }
                    }
                    res = await this.api(st.endpoint, { method: 'POST', body: fd });
                } else {
                    const payload = {};
                    const customFields = {};
                    let hasCustom = false;
                    for (const f of st.fields) {
                        if (f.type === 'file') continue;
                        let val = st.values[f.key];
                        if (f.type === 'number') {
                            val = (val === '' || val === null || val === undefined) ? null : Number(val);
                        } else if (val === '') {
                            val = null;
                        }
                        if (f.key.startsWith('cf__')) {
                            customFields[f.key.slice(4)] = val;
                            hasCustom = true;
                        } else {
                            payload[f.key] = val;
                        }
                    }
                    if (hasCustom) {
                        payload.custom_fields_json = customFields;
                    }
                    res = await this.api(st.endpoint, { method: st.method || 'PUT', body: JSON.stringify(payload) });
                }

                const savedKind = st.kind;
                const afterFn = st.after;
                this.cancelEdit();
                this.triggerConfirmPulse('edit_' + savedKind);
                this.notify('Changes saved successfully.');
                if (this.isPortalAdmin()) {
                    this.kpis = null;
                }
                if (typeof afterFn === 'function') {
                    await afterFn(res);
                }
            } finally {
                this.editState.saving = false;
            }
        },

        leadEditFields() {
            return [
                { key: 'consumer_name', label: 'Consumer Name', type: 'text' },
                { key: 'phone', label: 'Phone', type: 'text' },
                { key: 'ca_number', label: 'CA Number (Consumer Account No.)', type: 'text' },
                { key: 'pincode', label: 'Pincode', type: 'text' },
                { key: 'capacity_kw', label: 'Capacity (kW)', type: 'number' },
                { key: 'panel_capacity_wp', label: 'Panel Capacity (Wp)', type: 'number' },
                { key: 'connection_type', label: 'Connection Type', type: 'select', options: [
                    { value: 'residential', label: 'Residential' },
                    { value: 'commercial', label: 'Commercial' },
                    { value: 'rwa_society', label: 'RWA/Society' }
                ] },
                { key: 'whatsapp_location_link', label: 'WhatsApp Location Link', type: 'text', full: true },
                { key: 'address', label: 'Address', type: 'textarea', full: true },
                { key: 'remark', label: 'Website Remark', type: 'textarea', full: true },
                { key: 'next_follow_up_at', label: 'Next Follow-Up', type: 'datetime-local' },
                { key: 'follow_up_remarks', label: 'Follow-Up Remarks', type: 'textarea', full: true }
            ];
        },

        quotationEditFields() {
            return [
                { key: 'capacity', label: 'Capacity (kW)', type: 'number' },
                { key: 'panel_capacity_wp', label: 'Panel Wp', type: 'number' },
                { key: 'no_of_modules', label: 'No. of Modules', type: 'number' },
                { key: 'inverter_capacity', label: 'Inverter Capacity', type: 'text' },
                { key: 'rate', label: 'Rate (Rs./kW)', type: 'number' },
                { key: 'installation_charge', label: 'Installation Charge (Rs.)', type: 'number' },
                { key: 'other_charge', label: 'Other Charge (Rs.)', type: 'number' },
                { key: 'state', label: 'State', type: 'text' },
                { key: 'statesubsidy', label: 'State Subsidy', type: 'select', options: ['Yes', 'No'] },
                { key: 'centralsubsidy', label: 'Central Subsidy', type: 'select', options: ['Yes', 'No'] },
                { key: 'tataKit', label: 'Tata Kit', type: 'select', options: ['No', 'Yes'] }
            ];
        },

        normalizeQuoteRecord(q) {
            if (!q) return {};
            const calc = q.calculations_json || {};
            return {
                ...q,
                capacity: q.capacity ?? q.capacity_kw,
                installation_charge: q.installation_charge ?? calc.installation_charge ?? 0,
                other_charge: q.other_charge ?? calc.other_charge ?? 0,
                statesubsidy: q.statesubsidy ?? calc.statesubsidy ?? (Number(q.state_subsidy_est || 0) > 0 ? 'Yes' : 'No'),
                centralsubsidy: q.centralsubsidy ?? calc.centralsubsidy ?? (Number(q.central_subsidy_est || 0) > 0 ? 'Yes' : 'No'),
                tataKit: q.tataKit ?? calc.tataKit ?? calc.tata_kit_selected ?? 'No'
            };
        },

        assessmentEditFields() {
            const fields = [
                { key: 'site_consumer_name', label: 'Verified Consumer Name', type: 'text' },
                { key: 'site_phone', label: 'Verified Phone', type: 'text' },
                { key: 'site_address', label: 'Verified Address', type: 'textarea', full: true },
                { key: 'site_connection_type', label: 'Verified Connection Type', type: 'select', options: [
                    { value: 'residential', label: 'Residential' },
                    { value: 'commercial', label: 'Commercial' },
                    { value: 'rwa_society', label: 'RWA/Society' }
                ] },
                { key: 'date_of_dev_done', label: 'Date of Dev Done', type: 'date' },
                { key: 'client_name', label: 'Client Name', type: 'text' },
                { key: 'ca_number', label: 'CA Number (Consumer Account No.)', type: 'text' },
                { key: 'state_name', label: 'State Name', type: 'text' },
                { key: 'location', label: 'Location', type: 'text' },
                { key: 'roof_type', label: 'Roof Type', type: 'text' },
                { key: 'no_of_floors', label: 'Floors', type: 'number' },
                { key: 'project_capacity', label: 'Project Capacity (kW)', type: 'number' },
                { key: 'no_of_modules', label: 'No. of Modules', type: 'number' },
                { key: 'module_wp', label: 'Module Wp', type: 'number' },
                { key: 'module_make', label: 'Module Make', type: 'text' },
                { key: 'inverter_capacity', label: 'Inverter Capacity', type: 'text' },
                { key: 'inverter_make', label: 'Inverter Make', type: 'text' },
                { key: 'rcc_slab_thickness', label: 'RCC Slab Thickness', type: 'text' },
                { key: 'ac_cable_length', label: 'AC Cable Length', type: 'text' },
                { key: 'dc_cable_length', label: 'DC Cable Length', type: 'text' },
                { key: 'conduit_length', label: 'Conduit Length', type: 'text' },
                { key: 'earthing_cable_length', label: 'Earthing Cable Length', type: 'text' },
                { key: 'la_cable_length', label: 'LA Cable Length', type: 'text' },
                { key: 'existing_battery_dg', label: 'Existing Battery/DG', type: 'text' },
                { key: 'metallic_shed_tilt', label: 'Metallic Shed Tilt', type: 'text' },
                { key: 'shed_structure_type', label: 'Shed Structure Type', type: 'text' },
                { key: 'shed_tilt_direction', label: 'Shed Tilt Direction', type: 'text' },
                { key: 'structure_type_rcc', label: 'Structure Type (RCC)', type: 'text' },
                { key: 'overhang_possibility', label: 'Overhang Possibility', type: 'text' },
                { key: 'structure_height', label: 'Structure Height', type: 'text' },
                { key: 'solar_consultant', label: 'Solar Consultant', type: 'text' },
                { key: 'project_coordinator', label: 'Project Coordinator', type: 'text' },
                { key: 'remark_details', label: 'Remark Details', type: 'textarea', full: true }
            ];
            for (const def of (this.assessmentFormDefs || [])) {
                fields.push({ key: 'cf__' + def.field_key, label: def.field_label, type: 'text' });
            }
            return fields;
        },

        flattenAssessmentRecord(form, lead = null) {
            const f = form || {};
            const onsite = f.onsite_consumer_json || {};
            const cf = f.custom_fields_json || lead?.custom_fields_json || {};
            const out = {
                ...f,
                ca_number: f.ca_number || lead?.ca_number || '',
                site_consumer_name: onsite.site_consumer_name || lead?.consumer_name || '',
                site_phone: onsite.site_phone || lead?.phone || '',
                site_address: onsite.site_address || lead?.address || '',
                site_connection_type: onsite.site_connection_type || lead?.connection_type || 'residential',
            };
            for (const [k, v] of Object.entries(cf || {})) {
                out['cf__' + k] = v;
            }
            return out;
        },

        subsidyEditFields(allowed = []) {
            const statusOpts = [
                { value: 'not_processed', label: 'Not Processed' },
                { value: 'pending', label: 'Pending' },
                { value: 'in_progress', label: 'In Progress' },
                { value: 'disbursed', label: 'Subsidy Disbursed' },
                { value: 'subsidy_reimbursed', label: 'Subsidy Reimbursed' },
                { value: 'received', label: 'Received' }
            ];
            const catalog = [
                { key: 'central_app_no', label: 'Central Application No.', type: 'text' },
                { key: 'central_subsidy_status', label: 'Central Status', type: 'select', options: statusOpts },
                { key: 'central_portal_stage', label: 'Central Portal Stage', type: 'text' },
                { key: 'central_expected_amount', label: 'Central Expected (Rs.)', type: 'number' },
                { key: 'central_disbursed_amount', label: 'Central Disbursed (Rs.)', type: 'number' },
                { key: 'central_received_amount', label: 'Central Received (Rs.)', type: 'number' },
                { key: 'state_app_no', label: 'State Application No.', type: 'text' },
                { key: 'state_subsidy_status', label: 'State Status', type: 'select', options: statusOpts },
                { key: 'state_portal_stage', label: 'State Portal Stage', type: 'text' },
                { key: 'state_expected_amount', label: 'State Expected (Rs.)', type: 'number' },
                { key: 'state_disbursed_amount', label: 'State Disbursed (Rs.)', type: 'number' },
                { key: 'state_received_amount', label: 'State Received (Rs.)', type: 'number' },
                { key: 'collection_remarks', label: 'Collection Remarks', type: 'textarea', full: true }
            ];
            if (!allowed || allowed.length === 0) return catalog;
            const set = new Set(allowed);
            return catalog.filter(f => set.has(f.key));
        },

        serialEditFields() {
            return [
                { key: 'serial_number', label: 'Serial Number', type: 'text' },
                { key: 'quantity_used', label: 'Quantity Used', type: 'number' },
                { key: 'make_and_type', label: 'Make & Type', type: 'text' }
            ];
        },

        documentEditFields(slots = []) {
            const meta = {
                aadhaar_front: { label: 'Aadhaar Front (Image)', accept: 'image/*' },
                aadhaar_back: { label: 'Aadhaar Back (Image)', accept: 'image/*' },
                pan_front: { label: 'PAN Front (Image)', accept: 'image/*' },
                cancelled_cheque_image: { label: 'Cancelled Cheque (Image)', accept: 'image/*' },
                installation_site_image: { label: 'Installation Site (Image)', accept: 'image/*' },
                consumer_signature_image: { label: 'Consumer Signature (Image)', accept: 'image/*' },
                state_subsidy_security_cheque: { label: 'State Subsidy Security Cheque (Image)', accept: 'image/*' },
                central_subsidy_security_cheque: { label: 'Central Subsidy Security Cheque (Image)', accept: 'image/*' },
                electricity_bill_pdf: { label: 'Electricity Bill (PDF/Image)', accept: '.pdf,image/*' },
                vendor_customer_agreement_pdf: { label: 'Vendor-Customer Agreement (PDF/Image)', accept: '.pdf,image/*' },
                documentator_compiled_pdf: { label: 'Compiled Compliance PDF (PDF)', accept: 'application/pdf' },
                notary_document_pdf: { label: 'Notary Document (PDF/Image)', accept: '.pdf,image/*' }
            };
            const fields = slots.filter(s => meta[s]).map(s => ({
                key: s,
                label: meta[s].label,
                type: 'file',
                accept: meta[s].accept
            }));
            fields.push({ key: 'remarks', label: 'Replacement Remarks (Optional)', type: 'text', full: true });
            return fields;
        },

        async confirmDeleteSerial(projectId, serial) {
            if (!confirm(`Delete equipment serial "${serial.serial_number}" and restock ${serial.quantity_used || 1} unit(s)?`)) return;
            await this.api(`/api/projects/${projectId}/equipment-serials/${serial.id}`, { method: 'DELETE' });
            this.notify('Equipment serial deleted and inventory restocked.');
            if (this.isPortalAdmin()) this.kpis = null;
            if (this.projectDetailModal.open && this.projectDetailModal.project?.id === projectId) {
                await this.openAdminProject(projectId);
            }
        },

        notify(message, type = 'success') {
            this.toast = { show: true, message, type };
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        copyText(text, label = 'Copied') {
            if (!text) return;
            navigator.clipboard?.writeText(String(text));
            this.notify(`${label}: ${text}`);
        },

        formatDate(val) {
            if (!val) return '';
            return String(val).slice(0, 10);
        },

        formatVisitDateDisplay(val) {
            const iso = this.formatDate(val);
            if (!iso) return '';
            const m = iso.match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!m) return iso;
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            const monthIdx = Number(m[2]) - 1;
            if (monthIdx < 0 || monthIdx > 11) return iso;
            return `${m[3]} ${months[monthIdx]} ${m[1]}`;
        },

        toTimeInputValue(val) {
            if (!val) return '';
            const s = String(val).trim();
            const m12 = s.match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
            if (m12) {
                let h = Number(m12[1]);
                const min = m12[2];
                const meridiem = m12[3].toUpperCase();
                if (meridiem === 'PM' && h < 12) h += 12;
                if (meridiem === 'AM' && h === 12) h = 0;
                return `${String(h).padStart(2, '0')}:${min}`;
            }
            const m24 = s.match(/^(\d{1,2}):(\d{2})/);
            if (m24) {
                return `${String(Number(m24[1])).padStart(2, '0')}:${m24[2]}`;
            }
            return '';
        },

        formatVisitTimeDisplay(val) {
            if (!val) return '';
            const s = String(val).trim();
            if (/^\d{1,2}:\d{2}\s*(AM|PM)$/i.test(s)) return s.toUpperCase();
            const m24 = s.match(/^(\d{1,2}):(\d{2})/);
            if (!m24) return s;
            let h = Number(m24[1]);
            const min = m24[2];
            const meridiem = h >= 12 ? 'PM' : 'AM';
            h = h % 12 || 12;
            return `${String(h).padStart(2, '0')}:${min} ${meridiem}`;
        },

        formatVisitSchedule(lead) {
            if (!lead) return '';
            const d = this.formatVisitDateDisplay(lead.scheduled_visit_date);
            const t = this.formatVisitTimeDisplay(lead.scheduled_visit_time);
            return [d, t].filter(Boolean).join(' • ');
        },

        formatDateTime(val) {
            if (!val) return '';
            const s = String(val).replace('T', ' ');
            return s.slice(0, 16);
        },

        canAssignVisit(lead) {
            if (!lead) return false;
            const stage = String(lead.current_stage || '').toLowerCase();
            return ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up'].includes(stage);
        },

        subsidyStatusLabel(status) {
            switch (status) {
                case 'pending': return 'Pending';
                case 'in_progress': return 'In Progress';
                case 'disbursed':
                case 'subsidy_disbursed': return 'Subsidy Disbursed';
                case 'subsidy_reimbursed': return 'Subsidy Reimbursed';
                case 'received': return 'Received';
                default: return 'Not Processed';
            }
        },

        subsidyStatusBadgeClass(status) {
            switch (status) {
                case 'pending': return 'bg-amber-100 text-amber-800';
                case 'in_progress': return 'bg-blue-100 text-blue-800';
                case 'disbursed':
                case 'subsidy_disbursed':
                case 'subsidy_reimbursed':
                case 'received': return 'bg-emerald-100 text-emerald-800';
                default: return 'bg-slate-200 text-slate-700';
            }
        },

        portalMediaUrl(type, id, inline = true) {
            if (!type || !id) return '';
            return '/portal/media/' + encodeURIComponent(type) + '/' + encodeURIComponent(id) + (inline ? '?inline=1' : '?inline=0');
        },

        sanitizeDocCode(code, fallback = 'REF') {
            const raw = String(code || '').trim().replace(/[^A-Za-z0-9_-]+/g, '_').replace(/_+/g, '_').replace(/^[_-]+|[_-]+$/g, '');
            return (raw ? raw.slice(0, 48) : fallback);
        },

        sanitizeDocSegment(value, fallback = 'Document') {
            const raw = String(value || '').trim().replace(/[^A-Za-z0-9]+/g, '_').replace(/_+/g, '_').replace(/^_+|_+$/g, '');
            const trimmed = raw.slice(0, 60).replace(/_+$/g, '');
            return trimmed || fallback;
        },

        extractDocExt(pathOrUrl, fallback = 'pdf') {
            const raw = String(pathOrUrl || '').split('?')[0].split('#')[0];
            const dot = raw.lastIndexOf('.');
            if (dot === -1) return fallback;
            let ext = raw.slice(dot + 1).toLowerCase().replace(/[^a-z0-9]/g, '');
            if (ext === 'jpeg') ext = 'jpg';
            return ext || fallback;
        },

        cleanDocFilename(type, opts = {}) {
            const refCode = this.sanitizeDocCode(opts.refNo || opts.projectCode || opts.quoteNumber, 'REF');
            const projCode = this.sanitizeDocCode(opts.projectCode || opts.refNo, 'PRJ');
            const name = this.sanitizeDocSegment(opts.consumerName, 'Consumer');
            const ext = (def) => this.extractDocExt(opts.url || opts.ext, def);

            switch (type) {
                case 'quotation':
                    return `Ztrack_Quotation_${this.sanitizeDocCode(opts.refNo || opts.quoteNumber, 'QUOTE')}_${name}.pdf`;
                case 'site_assessment':
                    return `Ztrack_Site_Assessment_${refCode}_${name}.pdf`;
                case 'discrepancy':
                    return `Ztrack_Consumer_Discrepancy_${refCode}_${name}.pdf`;
                case 'kyc_agreement':
                    return `Ztrack_Vendor_Agreement_${refCode}_${name}.${ext('pdf')}`;
                case 'kyc_electricity_bill':
                    return `Ztrack_Electricity_Bill_${refCode}_${name}.${ext('pdf')}`;
                case 'documentator_compiled':
                    return `Ztrack_Compliance_Packet_${projCode}_${name}.pdf`;
                case 'notary':
                    return `Ztrack_Notary_Document_${projCode}_${name}.${ext('pdf')}`;
                case 'kyc_aadhaar_front':
                    return `Ztrack_Aadhaar_Front_${refCode}.${ext('jpg')}`;
                case 'kyc_aadhaar_back':
                    return `Ztrack_Aadhaar_Back_${refCode}.${ext('jpg')}`;
                case 'kyc_pan_front':
                    return `Ztrack_PAN_Card_${refCode}.${ext('jpg')}`;
                case 'kyc_cancelled_cheque':
                    return `Ztrack_Cancelled_Cheque_${refCode}.${ext('jpg')}`;
                case 'kyc_site_image':
                    return `Ztrack_Installation_Site_${refCode}.${ext('jpg')}`;
                case 'kyc_signature':
                    return `Ztrack_Consumer_Signature_${refCode}.${ext('jpg')}`;
                case 'kyc_state_security_cheque':
                    return `Ztrack_State_Security_Cheque_${projCode}.${ext('jpg')}`;
                case 'kyc_central_security_cheque':
                    return `Ztrack_Central_Security_Cheque_${projCode}.${ext('jpg')}`;
                case 'visit_selfie':
                    return `Ztrack_Site_Visit_Selfie_${refCode}.jpg`;
                case 'assessment_dev_sign':
                    return `Ztrack_Dev_Done_Sign_${projCode}.${ext('jpg')}`;
                case 'wiring_video':
                    return `Ztrack_Wiring_Video_${projCode}.${ext('mp4')}`;
                case 'equipment_serial':
                    return `Ztrack_Equipment_Serial_${this.sanitizeDocSegment(opts.equipmentType, 'Unit')}_${projCode}.${ext('jpg')}`;
                case 'proof': {
                    const code = String(opts.proofCode || '');
                    const map = {
                        state_subsidy_security_cheque: 'State_Security_Cheque',
                        central_subsidy_security_cheque: 'Central_Security_Cheque',
                        mc4_connector_panel: 'MC4_Connector_Panel',
                        inverter_mc4_tightness: 'Inverter_MC4_Tightness',
                        inverter_make_type: 'Inverter_Make_Type',
                        inverter_with_acdb_dcdb: 'Inverter_with_ACDB_DCDB',
                        la_earthing_connection: 'LA_Earthing_Connection',
                        la_with_solar_modules: 'LA_with_Solar_Modules',
                        acdb_termination: 'ACDB_Termination',
                        acdb_spd_earthing: 'ACDB_SPD_Earthing',
                        dcdb_spd_earthing: 'DCDB_SPD_Earthing',
                    };
                    const label = map[code] || this.sanitizeDocSegment(
                        code.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
                        'Installer_Proof'
                    );
                    return `Ztrack_${label}_${projCode}.${ext('jpg')}`;
                }
                default:
                    return `Ztrack_${this.sanitizeDocSegment(type, 'Document')}_${projCode}.${ext('pdf')}`;
            }
        },

        resolveMediaUrl(url) {
            if (!url) return '';
            const raw = String(url).trim();
            if (raw.startsWith('http://') || raw.startsWith('https://')) {
                return raw;
            }
            return raw.startsWith('/') ? raw : '/' + raw;
        },

        securityChequeMediaUrl(item, mediaType, download = false) {
            if (!item || !item.id) {
                return this.resolveMediaUrl(item?.photo_r2_url || item?.url || '');
            }
            const resolvedType = item.source === 'legacy_installer_proof' ? 'proof' : mediaType;
            return this.portalMediaUrl(resolvedType, item.id, !download);
        },

        canViewConsumerLocationLink() {
            return this.isPortalAdmin() || ['sales_executive', 'installer', 'collection_team'].includes(this.role);
        },

        resolveLocationUrl(rawUrl) {
            if (!rawUrl) return '';
            const raw = String(rawUrl).trim();
            if (!raw) return '';
            if (raw.startsWith('http://') || raw.startsWith('https://')) {
                return raw;
            }
            return 'https://' + raw;
        },

        sanitizeErrorMessage(status, json = null, err = null) {
            if (!status) {
                return 'Unable to reach server. Please check your internet connection and try again.';
            }
            if (status === 401 || status === 419) {
                return 'Your session has expired. Please sign in again.';
            }
            if (status >= 500) {
                return 'Something went wrong on our end. Please try again in a moment.';
            }

            const techPattern = /(SQLSTATE|PDOException|QueryException|DioException|SocketException|HttpException|Stack\s*trace|Internal Server Error|<!doctype|<html|\bHTTP\s*[45]\d{2}\b|\bError\s*[45]\d{2}\b|Too Many Attempts)/i;
            const cleanText = (val) => {
                if (typeof val !== 'string') return '';
                const t = val
                    .replace(/<[^>]*>/g, ' ')
                    .replace(/\s+/g, ' ')
                    .replace(/^(?:Error|HTTP)\s*\d{3}\s*[:\-â€“]\s*/i, '')
                    .replace(/\s*\(and \d+ more errors?\)\.?$/i, '')
                    .trim();
                if (!t || techPattern.test(t)) return '';
                return t;
            };

            const validationErrors = (json && typeof json.errors === 'object' && json.errors !== null) ? json.errors : {};
            const firstFieldMsg = cleanText(Object.values(validationErrors).flat().find(Boolean));
            const rawMsg = (json && json.message && json.message !== 'The given data was invalid.') ? json.message : '';
            const cleanMsg = cleanText(rawMsg);

            if (status === 422) {
                return firstFieldMsg || cleanMsg || 'Please check the entered details and try again.';
            }
            if (status === 403) {
                if (cleanMsg && /deactivated|assigned to another/i.test(cleanMsg)) {
                    return cleanMsg;
                }
                return 'You do not have permission to perform this action.';
            }
            if (status === 404) {
                return 'The requested record could not be found.';
            }
            if (status === 429) {
                return cleanMsg || 'Too many requests. Please wait a moment and try again.';
            }

            return firstFieldMsg || cleanMsg || 'Unable to process your request. Please try again.';
        },

        async api(url, options = {}) {
            const { cancelKey = null, dedupe = true, lockKey = null, ...fetchOptions } = options;
            const method = String(fetchOptions.method || 'GET').toUpperCase();

            // Deduplicate identical concurrent GET calls
            if (method === 'GET' && dedupe !== false && this._inFlightGets.has(url)) {
                const resCopy = await this._inFlightGets.get(url);
                return { ...resCopy };
            }

            // Prevent concurrent double-submissions on mutations
            const mutLockKey = (method !== 'GET' && lockKey !== false) ? (lockKey || `${method}:${url}`) : null;
            if (mutLockKey && this._inFlightMutations.has(mutLockKey)) {
                const dupErr = new Error('Please wait — your previous action is still processing.');
                dupErr.status = 409;
                dupErr.duplicate = true;
                dupErr.errors = {};
                throw dupErr;
            }

            // Abort stale in-flight request sharing the same cancelKey when URL changes
            if (cancelKey && typeof AbortController !== 'undefined') {
                const prev = this._abortControllers.get(cancelKey);
                if (prev && prev.url !== url) {
                    prev.controller.abort();
                    this._inFlightGets.delete(prev.url);
                }
                const controller = new AbortController();
                this._abortControllers.set(cancelKey, { url, controller });
                fetchOptions.signal = controller.signal;
            }

            const execute = async () => {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                const headers = {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                    ...(fetchOptions.headers || {})
                };
                if (!(fetchOptions.body instanceof FormData) && fetchOptions.body && !headers['Content-Type']) {
                    headers['Content-Type'] = 'application/json';
                }
                let res;
                try {
                    res = await fetch(url, {
                        credentials: 'same-origin',
                        ...fetchOptions,
                        headers
                    });
                } catch (networkErr) {
                    if (networkErr?.name === 'AbortError') {
                        const abortErr = new Error('Request cancelled');
                        abortErr.name = 'AbortError';
                        abortErr.aborted = true;
                        abortErr.status = 0;
                        abortErr.errors = {};
                        throw abortErr;
                    }
                    const msg = this.sanitizeErrorMessage(0, null, networkErr);
                    this.notify(msg, 'error');
                    const err = new Error(msg);
                    err.status = 0;
                    err.errors = {};
                    throw err;
                }
                const json = await res.json().catch(() => ({}));
                if (!res.ok || json.status === false) {
                    const validationErrors = (json && typeof json.errors === 'object' && json.errors !== null) ? json.errors : {};
                    const msg = this.sanitizeErrorMessage(res.status, json);
                    this.notify(msg, 'error');
                    if ((res.status === 401 || res.status === 419) && !this._sessionRedirecting) {
                        this._sessionRedirecting = true;
                        setTimeout(() => { window.location.assign('/login'); }, 900);
                    }
                    const err = new Error(msg);
                    err.status = res.status;
                    err.errors = validationErrors;
                    err.payload = json;
                    throw err;
                }
                return {
                    status: json.status ?? true,
                    message: json.message ?? '',
                    data: (json.data !== undefined && json.data !== null) ? json.data : json
                };
            };

            if (mutLockKey) {
                this._inFlightMutations.add(mutLockKey);
            }

            const pending = execute();
            if (method === 'GET' && dedupe !== false) {
                this._inFlightGets.set(url, pending);
            }

            try {
                const out = await pending;
                return method === 'GET' ? { ...out } : out;
            } finally {
                if (method === 'GET') {
                    this._inFlightGets.delete(url);
                }
                if (mutLockKey) {
                    this._inFlightMutations.delete(mutLockKey);
                }
                if (cancelKey) {
                    const active = this._abortControllers.get(cancelKey);
                    if (active && active.url === url) {
                        this._abortControllers.delete(cancelKey);
                    }
                }
            }
        },

        cleanQueryParams(raw = {}) {
            const clean = {};
            for (const [k, v] of Object.entries(raw)) {
                if (v !== undefined && v !== null && String(v).trim() !== '') {
                    clean[k] = String(v).trim();
                }
            }
            return clean;
        },

        setPageMeta(key, paginator, queryParams = {}) {
            this.pagination[key] = {
                current_page: Number(paginator?.current_page || 1),
                last_page: Math.max(1, Number(paginator?.last_page || 1)),
                total: Number(paginator?.total || 0),
                per_page: Number(paginator?.per_page || 25),
                prev_page_url: paginator?.prev_page_url || null,
                next_page_url: paginator?.next_page_url || null,
                queryParams: this.cleanQueryParams(queryParams),
            };
        },

        buildPageHref(key, targetPage) {
            const meta = this.pagination[key] || { queryParams: {} };
            const pageNum = Math.max(1, Math.min(Number(targetPage || 1), Number(meta.last_page || 1)));
            const params = new URLSearchParams();
            const active = meta.queryParams || {};
            for (const [k, v] of Object.entries(active)) {
                if (v !== undefined && v !== null && String(v) !== '') {
                    params.set(k, String(v));
                }
            }
            params.set('page', String(pageNum));
            return `${window.location.pathname}?${params.toString()}`;
        },

        syncBrowserQuery(queryParams = {}, page = 1) {
            if (!window.history?.replaceState) return;
            const params = new URLSearchParams(this.cleanQueryParams({ ...queryParams, page }));
            const qs = params.toString();
            window.history.replaceState({}, '', qs ? `${window.location.pathname}?${qs}` : window.location.pathname);
        },

        async ensureSectionLoaded(nextTab) {
            const sectionMap = {
                admin_kpis: 'admin', admin_employees: 'admin', admin_inventory: 'admin',
                admin_leads: 'admin', admin_website_data: 'admin', admin_projects: 'admin',
                admin_quotations: 'admin', admin_kyc: 'admin', admin_subsidies: 'admin',
                admin_complaints: 'manager', admin_audit: 'admin', admin_forms: 'admin',
                telesales_website_data: 'telesales', telesales_leads: 'telesales', telesales_followups: 'telesales',
                sales_visits: 'sales_exec', sales_followups: 'sales_exec',
                manager_projects: 'manager', manager_complaints: 'manager',
                doc_incoming: 'operations', subsidy_queue: 'operations', collection_queue: 'operations',
            };
            const section = sectionMap[nextTab];
            if (!section || this._loadedSections.has(section)) return;
            const loaders = {
                admin: () => import('./portal/admin.js'),
                telesales: () => import('./portal/telesales.js'),
                sales_exec: () => import('./portal/sales_exec.js'),
                manager: () => import('./portal/manager.js'),
                operations: () => import('./portal/operations.js'),
            };
            const loader = loaders[section];
            if (!loader) return;
            const mod = await loader();
            Object.assign(this, mod.default || mod);
            this._loadedSections.add(section);
        },

        async init() {
            import('./portal/rum.js').then(m => m.scheduleWebVitalsRum()).catch(() => {});
            const urlParams = new URLSearchParams(window.location.search);
            const initialPage = Math.max(1, parseInt(urlParams.get('page') || '1', 10) || 1);
            if (urlParams.get('tab') && ['current', 'new', 'follow_up', 'reverted_follow_up', 'visit_assigned', 'converted', 'all'].includes(urlParams.get('tab'))) {
                this.tsTab = urlParams.get('tab');
            }
            if (urlParams.has('pincode')) {
                this.tsFilters.pincode = urlParams.get('pincode') || '';
                this.adminLeadFilters.pincode = urlParams.get('pincode') || '';
                this.seFilters.pincode = urlParams.get('pincode') || '';
            }
            if (urlParams.has('search')) {
                this.tsFilters.search = urlParams.get('search') || '';
                this.adminProjectFilters.search = urlParams.get('search') || '';
            }
            if (urlParams.has('status')) {
                this.tsFilters.status = urlParams.get('status') || '';
                this.adminLeadFilters.status = urlParams.get('status') || '';
                this.adminProjectFilters.status = urlParams.get('status') || '';
            }
            if (urlParams.get('bucket')) {
                if (this.tab === 'admin_leads') this.leadBucket = urlParams.get('bucket');
                if (this.tab === 'admin_projects') this.projectBucket = urlParams.get('bucket');
            }
            if (urlParams.has('date')) {
                this.seFilters.date = urlParams.get('date') || '';
            }

            window.addEventListener('popstate', () => {
                if (this.tab === 'doc_incoming' && window.location.pathname === '/documentator/projects') {
                    this.docDetailPage.active = false;
                } else if (this.tab === 'manager_projects' && window.location.pathname === '/manager/projects') {
                    this.managerDetailPage.active = false;
                } else if (this.tab === 'sales_visits' && window.location.pathname === '/executive/visits') {
                    this.seVisitPage.active = false;
                }
            });
            await this.ensureSectionLoaded(this.tab);
            await this.switchTab(this.tab, initialPage);
            if (this.focusLeadId) {
                if (this.tab === 'telesales_leads') {
                    await this.openTsLeadDetail(this.focusLeadId);
                } else if (this.tab === 'sales_visits') {
                    await this.openSeVisitPage(this.focusLeadId, false);
                }
            }
            if (this.focusProjectId && this.tab === 'manager_projects') {
                await this.openManagerProjectDetail(this.focusProjectId, false);
            }
            if (this.focusProjectId && this.tab === 'doc_incoming') {
                await this.openDocProjectDetail(this.focusProjectId, false);
            }
            if (this.focusProjectId && this.tab === 'admin_projects') {
                await this.openAdminProject(this.focusProjectId);
            }
        },

        async switchTab(nextTab, initialPage = 1) {
            this.mobileMenuOpen = false;
            if (nextTab === 'telesales_website_data' && !this.isSupervisor && !this.isPortalAdmin()) {
                nextTab = 'telesales_leads';
            }
            this.tab = nextTab;
            if (nextTab !== 'sales_visits') this.seVisitPage.active = false;
            if (nextTab !== 'manager_projects') this.managerDetailPage.active = false;
            if (nextTab !== 'doc_incoming') this.docDetailPage.active = false;

            await this.ensureSectionLoaded(nextTab);

            const loaders = {
                admin_kpis: () => this.loadAdminKpis(),
                admin_employees: () => this.loadEmployees(initialPage),
                admin_inventory: () => this.loadInventory(initialPage, 1),
                admin_leads: () => this.loadAdminLeads(initialPage),
                admin_website_data: () => this.loadAdminWebsiteData(initialPage),
                admin_projects: () => this.loadAdminProjects(initialPage),
                admin_quotations: () => this.loadQuotations(initialPage),
                admin_kyc: () => this.loadKycVault(initialPage),
                admin_subsidies: () => this.loadAdminSubsidies(initialPage),
                admin_complaints: () => this.loadComplaints(initialPage),
                admin_audit: () => this.loadAuditLogs(initialPage),
                admin_forms: () => this.loadFormDefinitions(),
                telesales_website_data: () => this.loadTsWebsiteData(initialPage),
                telesales_leads: () => this.loadTsLeads(initialPage),
                telesales_followups: () => this.loadTsFollowUps(initialPage),
                sales_visits: () => this.loadSalesVisits(initialPage),
                sales_followups: () => this.loadSalesFollowUps(initialPage),
                manager_projects: () => this.loadManagerProjects(initialPage),
                manager_complaints: () => this.loadComplaints(initialPage),
                doc_incoming: () => this.loadDocProjects(initialPage),
                subsidy_queue: () => this.loadSubProjects(initialPage),
                collection_queue: () => this.loadCollectionProjects(initialPage),
            };
            const deptSubRoleMap = {
                telesales_website_data: 'tele_sales',
                telesales_leads: 'tele_sales',
                telesales_followups: 'tele_sales',
                sales_visits: 'sales_executive',
                sales_followups: 'sales_executive',
                doc_incoming: 'documentator',
                subsidy_queue: 'subsidy_team',
            };
            const deptSubRole = deptSubRoleMap[nextTab] || null;
            const tasks = [];
            if (loaders[nextTab]) {
                tasks.push(loaders[nextTab]());
            }
            if (this.canAssignDepartmentMembers() && (this.isSupervisor || deptSubRole)) {
                tasks.push(this.loadSupervisorMembers(this.isPortalAdmin() ? deptSubRole : null));
            }
            if (tasks.length > 0) {
                await Promise.all(tasks);
            }
        },

        async loadSupervisorMembers(subRoleOverride = null) {
            if (!this.canAssignDepartmentMembers()) return;
            try {
                const qs = subRoleOverride ? `?sub_role=${encodeURIComponent(subRoleOverride)}` : '';
                const d = await this.api(`/api/supervisor/members${qs}`);
                this.supervisorMembers = d.data?.members || [];
            } catch (_) {
                this.supervisorMembers = [];
            }
        },
        async supervisorAssignProject(projectId, memberId, key = null, subRoleOverride = null) {
            const targetId = memberId || this.supervisorAssignSelections[key || `proj_${projectId}`];
            if (!targetId) {
                this.notify('Select a team member first.', 'error');
                return;
            }
            const lockKey = key || `proj_${projectId}`;
            this.supervisorAssigningKey = lockKey;
            try {
                const payload = { member_id: Number(targetId) };
                if (this.isPortalAdmin() && subRoleOverride) {
                    payload.sub_role = subRoleOverride;
                }
                const res = await this.api(`/api/supervisor/projects/${projectId}/assign-member`, {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                this.triggerConfirmPulse(lockKey);
                this.notify(res.message || 'Project assigned to team member.');
                await Promise.all([
                    this.loadSupervisorMembers(this.isPortalAdmin() ? subRoleOverride : null),
                    this.tab === 'manager_projects' ? this.loadManagerProjects(this.pagination.managerProjects.current_page) : Promise.resolve(),
                    this.tab === 'doc_incoming' ? this.loadDocProjects(this.pagination.docProjects.current_page) : Promise.resolve(),
                    this.tab === 'doc_incoming' && this.docDetailPage.active && this.docDetailPage.project?.id === projectId ? this.openDocProjectDetail(projectId, false) : Promise.resolve(),
                    this.tab === 'subsidy_queue' ? this.loadSubProjects(this.pagination.subProjects.current_page) : Promise.resolve(),
                ]);
            } finally {
                this.supervisorAssigningKey = '';
            }
        },
        async supervisorAssignLead(leadId, memberId, key = null, visitDate = null, subRoleOverride = null, visitTime = null) {
            const targetId = memberId || this.supervisorAssignSelections[key || `lead_${leadId}`];
            if (!targetId) {
                this.notify('Select a team member first.', 'error');
                return;
            }
            const lockKey = key || `lead_${leadId}`;
            this.supervisorAssigningKey = lockKey;
            try {
                const payload = { member_id: Number(targetId) };
                if (visitDate) {
                    payload.scheduled_visit_date = visitDate;
                }
                if (visitTime) {
                    payload.scheduled_visit_time = visitTime;
                }
                if (this.isPortalAdmin() && subRoleOverride) {
                    payload.sub_role = subRoleOverride;
                }
                const res = await this.api(`/api/supervisor/leads/${leadId}/assign-member`, {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                this.triggerConfirmPulse(lockKey);
                this.notify(res.message || 'Assigned to team member.');
                await Promise.all([
                    this.loadSupervisorMembers(this.isPortalAdmin() ? subRoleOverride : null),
                    this.tab === 'telesales_leads' ? this.loadTsLeads(this.pagination.tsLeads.current_page) : Promise.resolve(),
                    this.tab === 'telesales_followups' ? this.loadTsFollowUps(this.pagination.tsFollowUps.current_page) : Promise.resolve(),
                    this.tab === 'sales_visits' ? this.loadSalesVisits(this.pagination.seVisits.current_page) : Promise.resolve(),
                    this.tab === 'sales_visits' && this.seVisitPage.active && this.seVisitPage.visit?.id === leadId ? this.openSeVisitPage(leadId, false) : Promise.resolve(),
                ]);
            } finally {
                this.supervisorAssigningKey = '';
            }
        },
        groupProjectSerials(serials = []) {
            const defs = [
                { key: 'solar_panel', label: 'Solar Panels' },
                { key: 'solar_inverter', label: 'Solar Inverter' },
                { key: 'data_logger', label: 'Data Logger' },
            ];
            const known = new Set(defs.map(d => d.key));
            const groups = defs
                .map(d => ({ ...d, items: serials.filter(s => s.equipment_type === d.key) }))
                .filter(g => g.items.length > 0);
            const others = serials.filter(s => !known.has(s.equipment_type));
            if (others.length > 0) {
                groups.push({ key: 'other', label: 'Other Equipment', items: others });
            }
            return groups;
        },
        copyDocSerials(project) {
            if (!project) return;
            const lines = [`Project: ${project.project_code || ''}`];
            const append = (label, arr) => {
                lines.push(`\n${label} (${(arr || []).length}):`);
                (arr || []).forEach((s, i) => {
                    const extra = [s.panel_capacity_wp ? `${s.panel_capacity_wp} Wp` : null, s.make_and_type || null].filter(Boolean).join(' | ');
                    lines.push(`${i + 1}. ${s.serial_number}${extra ? ' (' + extra + ')' : ''}`);
                });
            };
            append('Solar Panel Serials', project.panel_serials);
            append('Inverter Serial No.', project.inverter_serials);
            append('Data Logger Serial No.', project.data_logger_serials);
            this.copyText(lines.join('\n'), 'All serials copied');
        },
        downloadDocSerialsCsv(project) {
            if (!project) return;
            const rows = ['equipment_type,serial_number,panel_capacity_wp,make_and_type,quantity_used,scanned_at'];
            const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
            const pushGroup = (type, arr) => {
                (arr || []).forEach(s => {
                    rows.push([esc(s.equipment_type || type), esc(s.serial_number), esc(s.panel_capacity_wp), esc(s.make_and_type), esc(s.quantity_used || 1), esc(s.scanned_at)].join(','));
                });
            };
            pushGroup('solar_panel', project.panel_serials);
            pushGroup('solar_inverter', project.inverter_serials);
            pushGroup('data_logger', project.data_logger_serials);
            const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `Ztrack_Equipment_Serials_${this.sanitizeDocCode(project.project_code, 'PRJ')}.csv`;
            a.click();
            URL.revokeObjectURL(url);
            this.notify('Equipment serials CSV downloaded.');
        },
        syncQuoteDefaults() {
            const cap = Number(this.quoteModal.capacity || 0);
            const wp = Number(this.quoteModal.panel_capacity_wp || 550);
            if (cap > 0 && wp > 0) {
                this.quoteModal.no_of_modules = Math.max(1, Math.ceil((cap * 1000) / wp));
                this.quoteModal.inverter_capacity = `${cap} kW`;
            }
        },
        normalizeQuoteState(rawState) {
            const val = String(rawState || '').trim().toLowerCase();
            if (['delhi', 'new delhi', 'dl', 'delhi ncr', 'nct of delhi'].includes(val)) return 'Delhi';
            if (['up', 'u.p.', 'uttar pradesh'].includes(val)) return 'UP';
            return rawState ? String(rawState).trim() : 'Delhi';
        },
        defaultCentralSubsidyFor(project) {
            const cap = Number(project?.lead?.capacity_kw || 3);
            if (cap <= 2) return Math.round(cap * 30000);
            if (cap < 3) return Math.round(60000 + (cap - 2) * 18000);
            return 78000;
        },
        defaultStateSubsidyFor(project) {
            const rawState = String(project?.lead?.state || project?.consumer_details?.state || '').trim().toLowerCase();
            const isUp = ['up', 'u.p.', 'uttar pradesh'].includes(rawState);
            const cap = Number(project?.lead?.capacity_kw || 3);
            return isUp ? Math.min(30000, Math.round(cap * 15000)) : Math.min(78000, Math.round(cap * 26000));
        },
        openQuoteModal(lead) {
            const cap = Number(lead?.capacity_kw || 3);
            const wp = Number(lead?.panel_capacity_wp || 550);
            const modules = Math.max(1, Math.ceil((cap * 1000) / Math.max(1, wp)));
            this.quoteModal = {
                open: true,
                submitting: false,
                error: '',
                lead,
                capacity: cap,
                panel_capacity_wp: wp,
                no_of_modules: modules,
                inverter_capacity: `${cap} kW`,
                rate: (this.tab === 'sales_visits' || this.role === 'sales_executive') ? 54000 : 55000,
                state: this.normalizeQuoteState(lead?.state),
                installation_charge: 0,
                other_charge: 0,
                statesubsidy: 'Yes',
                centralsubsidy: 'Yes',
                tataKit: 'No',
                result: null
            };
        },
        async submitQuoteModal(isOnSite = false) {
            if (this.quoteModal.submitting) return;
            const l = this.quoteModal.lead;
            if (!l?.id) return;
            this.quoteModal.submitting = true;
            this.quoteModal.error = '';
            try {
                const endpoint = isOnSite ? `/api/executive/visits/${l.id}/quotation` : `/api/telesales/leads/${l.id}/quotation`;
                const cap = Number(this.quoteModal.capacity || l.capacity_kw || 3);
                const wp = Number(this.quoteModal.panel_capacity_wp || 550);
                const modules = Number(this.quoteModal.no_of_modules || Math.max(1, Math.ceil((cap * 1000) / Math.max(1, wp))));
                const invCap = String(this.quoteModal.inverter_capacity || `${cap} kW`).trim();
                const d = await this.api(endpoint, {
                    method: 'POST',
                    body: JSON.stringify({
                        capacity: cap,
                        panel_capacity_wp: wp,
                        no_of_modules: modules,
                        inverter_capacity: invCap,
                        rate: Number(this.quoteModal.rate || 54000),
                        state: this.quoteModal.state || 'Delhi',
                        installation_charge: Number(this.quoteModal.installation_charge || 0),
                        other_charge: Number(this.quoteModal.other_charge || 0),
                        statesubsidy: this.quoteModal.statesubsidy,
                        centralsubsidy: this.quoteModal.centralsubsidy,
                        tataKit: this.quoteModal.tataKit
                    })
                });
                this.quoteModal.result = d.data;
                this.notify(`Quotation ${d.data?.quote_number || ''} generated and PDF saved!`);
                if (isOnSite) {
                    await this.loadSalesVisits();
                    if (this.seVisitPage.active && this.seVisitPage.visit?.id === l.id) {
                        await this.openSeVisitPage(l.id, false);
                    }
                } else {
                    await this.loadTsLeads();
                    if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === l.id) {
                        await this.openTsLeadDetail(l.id);
                    }
                }
            } catch (err) {
                this.quoteModal.error = err.message || 'Failed to generate quotation.';
            } finally {
                this.quoteModal.submitting = false;
            }
        },
        async markQuoteWhatsappShared(quotationId) {
            if (!quotationId) return;
            try {
                await this.api(`/api/quotations/${quotationId}/share-whatsapp`, { method: 'POST', body: JSON.stringify({}) });
            } catch (_) {}
        }
    };
});

Alpine.start();
