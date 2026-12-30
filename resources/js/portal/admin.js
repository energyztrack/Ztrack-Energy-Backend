export default {
    async loadAdminKpis() {
        this.setSectionLoading('adminKpis', true);
        try {
            const [k, o] = await Promise.all([
                this.api('/api/admin/overview', { cancelKey: 'adminOverview' }),
                this.api('/api/admin/daily-occupancy', { cancelKey: 'adminOccupancy' }),
            ]);
            this.kpis = k.data.overview;
            this.occupancy = o.data;
            if (k.data?.sidebar_counts) {
                this.applySidebarCounts(k.data.sidebar_counts);
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('adminKpis', false);
        }
    },
    async loadEmployees(page = 1) {
        this.setSectionLoading('employees', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/admin/employees?${params.toString()}`, { cancelKey: 'adminEmployees' });
            this.employees = d.data.employees.data || [];
            this.setPageMeta('employees', d.data.employees, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('employees', false);
        }
    },
    async createEmployee() {
        if (this.empFormSaving) return;
        this.empFormSaving = true;
        this.empFormError = '';
        this.empFormErrors = {};
        try {
            const email = String(this.empForm.email || '').trim();
            const pinCode = String(this.empForm.pin_code || '').trim();
            const payload = {
                ...this.empForm,
                name: String(this.empForm.name || '').trim(),
                email: email === '' ? null : email,
                phone: String(this.empForm.phone || '').trim(),
                pin_code: pinCode === '' ? null : pinCode,
                role: 'employee',
                is_supervisor: this.canBeSupervisor(this.empForm.sub_role) ? Boolean(this.empForm.is_supervisor) : false,
                assigned_pincodes: String(this.empForm.pincodes_csv || '').split(',').map(s => s.trim()).filter(Boolean)
            };
            await this.api('/api/admin/employees', { method: 'POST', body: JSON.stringify(payload) });
            this.empForm.name = '';
            this.empForm.email = '';
            this.empForm.phone = '';
            this.empForm.password = '';
            this.empForm.pin_code = '';
            this.empForm.is_supervisor = false;
            this.notify('Employee created');
            await this.loadEmployees(1);
        } catch (err) {
            this.empFormErrors = (err && typeof err.errors === 'object' && err.errors !== null) ? err.errors : {};
            this.empFormError = err?.message || 'Unable to create employee. Please check the entered details.';
        } finally {
            this.empFormSaving = false;
        }
    },
    openEditEmployee(emp) {
        const pincodes = Array.isArray(emp.assigned_pincodes)
            ? emp.assigned_pincodes
            : (emp.employee_profile?.assigned_pincodes || []);
        this.editEmpModal = {
            open: true,
            saving: false,
            error: '',
            errors: {},
            id: emp.id,
            name: emp.name || '',
            email: emp.email || '',
            phone: emp.phone || '',
            password: '',
            role: emp.role || 'employee',
            sub_role: emp.sub_role || 'sales_executive',
            is_supervisor: this.canBeSupervisor(emp.sub_role) ? Boolean(emp.is_supervisor) : false,
            is_active: emp.is_active !== false,
            pincodes_csv: pincodes.join(','),
            max_daily_visits: emp.max_daily_visits || emp.employee_profile?.max_daily_visits || 5,
            pin_code: '',
            clear_pin: false
        };
    },
    async saveEditEmployee() {
        const m = this.editEmpModal;
        if (!m.id || m.saving) return;
        m.saving = true;
        m.error = '';
        m.errors = {};
        try {
            const email = String(m.email || '').trim();
            const payload = {
                name: String(m.name || '').trim(),
                email: email === '' ? null : email,
                phone: String(m.phone || '').trim(),
                role: m.role,
                sub_role: m.role === 'employee' ? m.sub_role : null,
                is_supervisor: (m.role === 'employee' && this.canBeSupervisor(m.sub_role)) ? Boolean(m.is_supervisor) : false,
                is_active: Boolean(m.is_active),
                assigned_pincodes: String(m.pincodes_csv || '').split(',').map(s => s.trim()).filter(Boolean),
                max_daily_visits: Number(m.max_daily_visits || 5),
                clear_pin: Boolean(m.clear_pin),
            };
            if (m.password && m.password.trim().length > 0) {
                payload.password = m.password.trim();
            }
            if (m.pin_code && m.pin_code.trim().length > 0) {
                payload.pin_code = m.pin_code.trim();
            }
            await this.api(`/api/admin/employees/${m.id}`, { method: 'PUT', body: JSON.stringify(payload) });
            this.editEmpModal.open = false;
            this.triggerConfirmPulse('emp_' + m.id);
            this.notify('Employee updated successfully');
            await this.loadEmployees(this.pagination.employees.current_page || 1);
        } catch (err) {
            m.errors = (err && typeof err.errors === 'object' && err.errors !== null) ? err.errors : {};
            m.error = err?.message || 'Unable to update employee. Please check the entered details.';
        } finally {
            m.saving = false;
        }
    },
    async loadInventory(invPage = null, txPage = null) {
        this.setSectionLoading('inventory', true);
        try {
            const targetInvPage = invPage ?? this.pagination.inventory.current_page ?? 1;
            const targetTxPage = txPage ?? this.pagination.invTransactions.current_page ?? 1;
            const invQp = this.cleanQueryParams({ per_page: 25 });
            const txQp = this.cleanQueryParams({ per_page: 25 });
            const [inv, tx] = await Promise.all([
                this.api(`/api/admin/inventory?${new URLSearchParams({ ...invQp, page: String(targetInvPage) }).toString()}`, { cancelKey: 'adminInventory' }),
                this.api(`/api/admin/inventory/transactions?${new URLSearchParams({ ...txQp, page: String(targetTxPage) }).toString()}`, { cancelKey: 'adminInvTx' })
            ]);
            this.inventory = inv.data.inventory.data || [];
            this.lowStockAlerts = inv.data.low_stock_alerts || [];
            this.invTransactions = tx.data.transactions.data || [];
            this.setPageMeta('inventory', inv.data.inventory, invQp);
            this.setPageMeta('invTransactions', tx.data.transactions, txQp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('inventory', false);
        }
    },
    async loadInventoryPage(page = 1) {
        await this.loadInventory(page, this.pagination.invTransactions.current_page || 1);
    },
    async loadInvTransactionsPage(page = 1) {
        await this.loadInventory(this.pagination.inventory.current_page || 1, page);
    },
    async createInventory() {
        await this.api('/api/admin/inventory', { method: 'POST', body: JSON.stringify(this.invForm) });
        this.notify('Inventory SKU added');
        this.invForm.sku = '';
        this.invForm.item_name = '';
        await this.loadInventory(1, 1);
    },
    openResupplyModal(item) {
        this.resupplyModal = { open: true, item, resupply_quantity: 20, supplier_invoice_no: '', remarks: '' };
    },
    async submitResupply() {
        const m = this.resupplyModal;
        await this.api(`/api/admin/inventory/${m.item.id}/resupply`, {
            method: 'POST',
            body: JSON.stringify({
                resupply_quantity: Number(m.resupply_quantity),
                supplier_invoice_no: m.supplier_invoice_no,
                remarks: m.remarks
            })
        });
        this.resupplyModal.open = false;
        this.notify('Stock resupplied!');
        await this.loadInventory();
    },
    async loadAdminLeads(page = 1) {
        this.setSectionLoading('adminLeads', true);
        try {
            const qp = this.cleanQueryParams({
                bucket: this.leadBucket,
                current_stage: this.adminLeadFilters.status,
                status: this.adminLeadFilters.status,
                pincode: this.adminLeadFilters.pincode,
                per_page: 25,
            });
            const apiParams = this.cleanQueryParams({
                bucket: this.leadBucket,
                current_stage: this.adminLeadFilters.status,
                pincode: this.adminLeadFilters.pincode,
                per_page: 25,
                page,
            });
            const d = await this.api(`/api/admin/leads?${new URLSearchParams(apiParams).toString()}`, { cancelKey: 'adminLeads' });
            this.adminLeads = d.data.leads.data || [];
            this.setPageMeta('adminLeads', d.data.leads, qp);
            if (this.tab === 'admin_leads') this.syncBrowserQuery(qp, this.pagination.adminLeads.current_page);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('adminLeads', false);
        }
    },
    adminWebsiteQueryParams() {
        const f = this.adminWebsiteFilters;
        return this.cleanQueryParams({
            occupancy: f.occupancy && f.occupancy !== 'all' ? f.occupancy : '',
            tele_sales_id: f.tele_sales_id,
            date_from: f.date_from,
            date_to: f.date_to,
            pincode: f.pincode,
            search: f.search,
            from: f.from,
            to: f.to,
        });
    },
    async loadAdminWebsiteData(page = 1) {
        this.setSectionLoading('adminWebsiteData', true);
        try {
            const qp = this.cleanQueryParams({
                ...this.adminWebsiteQueryParams(),
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/admin/website-data?${params.toString()}`, { cancelKey: 'adminWebsiteData' });
            this.adminWebsiteLeads = d.data.website_leads?.data || [];
            this.adminWebsiteAgents = d.data.tele_sales_agents || [];
            if (d.data.counts) {
                this.adminWebsiteCounts = d.data.counts;
                this.tsWebsiteCounts = {
                    ...this.tsWebsiteCounts,
                    total: d.data.counts.total,
                    unclaimed: d.data.counts.unclaimed,
                    occupied: d.data.counts.occupied,
                };
            }
            this.setPageMeta('adminWebsiteData', d.data.website_leads, qp);
            if (this.tab === 'admin_website_data') {
                this.syncBrowserQuery(qp, this.pagination.adminWebsiteData.current_page);
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('adminWebsiteData', false);
        }
    },
    async applyAdminWebsiteQuickRange(fromVal, toVal) {
        this.adminWebsiteFilters.from = String(fromVal);
        this.adminWebsiteFilters.to = String(toVal);
        await this.loadAdminWebsiteData(1);
    },
    async resetAdminWebsiteFilters() {
        this.adminWebsiteFilters = { occupancy: 'all', tele_sales_id: '', date_from: '', date_to: '', pincode: '', search: '', from: '', to: '' };
        await this.loadAdminWebsiteData(1);
    },
    async downloadAdminWebsiteExcel(format = 'xlsx') {
        if (this.adminWebsiteExporting) return;
        this.adminWebsiteExporting = true;
        try {
            const qp = this.cleanQueryParams({
                ...this.adminWebsiteQueryParams(),
                format,
            });
            const qs = new URLSearchParams(qp).toString();
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const res = await fetch(`/api/admin/website-data/export?${qs}`, {
                credentials: 'same-origin',
                headers: {
                    'Accept': '*/*',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
            });
            if (!res.ok) {
                const errJson = await res.json().catch(() => ({}));
                this.notify(this.sanitizeErrorMessage(res.status, errJson), 'error');
                return;
            }
            const blob = await res.blob();
            const cd = res.headers.get('Content-Disposition') || '';
            const match = cd.match(/filename="?([^"]+)"?/i);
            const fallbackName = `ztrack_website_data.${format === 'csv' ? 'csv' : 'xlsx'}`;
            const filename = match ? match[1] : fallbackName;
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            this.notify(`Exported ${filename}`);
        } catch (err) {
            this.notify(this.sanitizeErrorMessage(0, null, err), 'error');
        } finally {
            this.adminWebsiteExporting = false;
        }
    },
    async loadAdminProjects(page = 1) {
        this.setSectionLoading('adminProjects', true);
        try {
            const qp = this.cleanQueryParams({
                bucket: this.projectBucket,
                status: this.adminProjectFilters.status,
                search: this.adminProjectFilters.search,
                per_page: 25,
            });
            const apiParams = new URLSearchParams({ ...qp, page: String(page) });
            const requests = [this.api(`/api/admin/projects?${apiParams.toString()}`, { cancelKey: 'adminProjects' })];
            if (this.employees.length === 0) {
                requests.push(this.api('/api/admin/employees?per_page=100', { cancelKey: 'adminEmployeesPreload' }));
            }
            const [d, empRes] = await Promise.all(requests);
            this.adminProjects = d.data.projects.data || [];
            this.setPageMeta('adminProjects', d.data.projects, qp);
            if (this.tab === 'admin_projects') this.syncBrowserQuery(qp, this.pagination.adminProjects.current_page);
            if (empRes) {
                this.employees = empRes.data.employees.data || [];
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('adminProjects', false);
        }
    },
    openAssignProjectModal(project, inline = false) {
        this.assignProjectModal = {
            open: !inline,
            project,
            tele_sales_id: project.tele_sales_id ? String(project.tele_sales_id) : '',
            sales_executive_id: project.sales_executive_id ? String(project.sales_executive_id) : '',
            manager_id: project.manager_id ? String(project.manager_id) : '',
            installer_id: project.installer_id ? String(project.installer_id) : '',
            documentator_id: project.documentator_id ? String(project.documentator_id) : '',
            subsidy_team_id: project.subsidy_team_id ? String(project.subsidy_team_id) : '',
            collection_team_id: project.collection_team_id ? String(project.collection_team_id) : '',
        };
    },
    async saveProjectAssignments() {
        const m = this.assignProjectModal;
        const toIntOrNull = (val) => val ? Number(val) : null;
        await this.api(`/api/admin/projects/${m.project.id}/assignments`, {
            method: 'PATCH',
            body: JSON.stringify({
                tele_sales_id: toIntOrNull(m.tele_sales_id),
                sales_executive_id: toIntOrNull(m.sales_executive_id),
                manager_id: toIntOrNull(m.manager_id),
                installer_id: toIntOrNull(m.installer_id),
                documentator_id: toIntOrNull(m.documentator_id),
                subsidy_team_id: toIntOrNull(m.subsidy_team_id),
                collection_team_id: toIntOrNull(m.collection_team_id),
            })
        });
        this.assignProjectModal.open = false;
        this.inlineAssignKey = null;
        this.triggerConfirmPulse('adminProj_' + m.project.id);
        this.notify('Project team assignments updated!');
        await this.loadAdminProjects();
    },
    async openAdminProject(projectId) {
        this.cancelEdit();
        this.projectDetailModal = { open: true, loading: true, project: null, media: null, perms: {} };
        try {
            const d = await this.api(`/api/admin/projects/${projectId}`, { cancelKey: 'adminProjectDetail' });
            this.projectDetailModal = {
                open: true,
                loading: false,
                project: d.data.project,
                media: d.data.media_summary,
                perms: d.data.edit_permissions || {}
            };
        } catch (err) {
            this.projectDetailModal.loading = false;
            if (!err?.aborted) {
                this.projectDetailModal.open = false;
            }
        }
    },
    async lookupAdminSerial() {
        const code = String(this.serialLookup.query || '').trim().toUpperCase();
        if (!code) {
            this.serialLookup.error = 'Enter a barcode or serial number.';
            this.serialLookup.result = null;
            return;
        }
        this.serialLookup.loading = true;
        this.serialLookup.error = '';
        this.serialLookup.result = null;
        try {
            const d = await this.api(`/api/admin/serials/${encodeURIComponent(code)}`, { cancelKey: 'adminSerialLookup' });
            this.serialLookup.result = d.data;
        } catch (err) {
            if (!err?.aborted) {
                this.serialLookup.error = err?.message || 'Serial number not found.';
            }
        } finally {
            this.serialLookup.loading = false;
        }
    },
    async loadQuotations(page = 1) {
        this.setSectionLoading('quotations', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/admin/quotations?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'adminQuotations' });
            this.quotations = d.data.quotations.data || [];
            this.setPageMeta('quotations', d.data.quotations, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('quotations', false);
        }
    },
    async loadKycVault(page = 1) {
        this.setSectionLoading('kycVault', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const k = await this.api(`/api/admin/kyc-vault?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'adminKycVault' });
            this.kycVault = k.data.kyc_documents.data || [];
            this.setPageMeta('kycVault', k.data.kyc_documents, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('kycVault', false);
        }
    },
    async verifyKyc(id, status) {
        const snapshot = this.kycVault.map(doc => ({ ...doc }));
        this.kycVault = this.kycVault.map(doc => doc.id === id ? { ...doc, verification_status: status } : doc);
        try {
            await this.api(`/api/admin/kyc-vault/${id}/verify`, { method: 'PUT', body: JSON.stringify({ verification_status: status }) });
            this.triggerConfirmPulse('kyc_' + id);
            this.notify(`KYC marked ${status}`);
            await this.loadKycVault(this.pagination.kycVault.current_page);
        } catch (err) {
            this.kycVault = snapshot;
        }
    },
    async loadAdminSubsidies(page = 1) {
        this.setSectionLoading('subsidyProjects', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/admin/subsidies?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'adminSubsidies' });
            this.subsidyProjects = d.data.projects.data || [];
            this.setPageMeta('subsidyProjects', d.data.projects, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('subsidyProjects', false);
        }
    },
    async loadAuditLogs(page = 1) {
        this.setSectionLoading('auditLogs', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/super-admin/audit-logs?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'adminAuditLogs' });
            this.auditLogs = d.data.audit_logs.data || [];
            this.setPageMeta('auditLogs', d.data.audit_logs, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('auditLogs', false);
        }
    },
    async loadFormDefinitions() {
        this.setSectionLoading('formDefinitions', true);
        try {
            const d = await this.api('/api/super-admin/form-definitions', { cancelKey: 'adminFormDefs' });
            this.formDefinitions = d.data.form_definitions || [];
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('formDefinitions', false);
        }
    },
    async createFormDefinition() {
        await this.api('/api/super-admin/form-definitions', { method: 'POST', body: JSON.stringify(this.newFormDef) });
        this.notify('Dynamic form field added!');
        this.newFormDef.field_key = '';
        this.newFormDef.field_label = '';
        this.newFormDef.is_required = false;
        await this.loadFormDefinitions();
    },
    async toggleFormDef(def, field) {
        const previousVal = Boolean(def[field]);
        def[field] = !previousVal;
        try {
            await this.api(`/api/super-admin/form-definitions/${def.id}`, {
                method: 'PUT',
                body: JSON.stringify({ [field]: def[field] })
            });
            this.triggerConfirmPulse('formDef_' + def.id);
            this.notify('Dynamic form field updated!');
            await this.loadFormDefinitions();
        } catch (_) {
            def[field] = previousVal;
        }
    },
};
