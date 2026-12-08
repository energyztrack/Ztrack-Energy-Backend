export default {
    async loadTsWebsiteData(page = 1) {
        this.setSectionLoading('tsWebsiteData', true);
        try {
            const f = this.tsWebsiteFilters;
            const qp = this.cleanQueryParams({
                occupancy: f.occupancy && f.occupancy !== 'all' ? f.occupancy : '',
                pincode: f.pincode,
                search: f.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/website-data?${params.toString()}`, { cancelKey: 'tsWebsiteData' });
            const incomingLeads = d.data.leads?.data || [];
            this.tsWebsiteLeads = incomingLeads.map((row) => {
                const badge = this.tsBulkAssignedLabels?.[row.id];
                if (badge && Number(row.tele_sales_id) === Number(badge.memberId)) {
                    return { ...row, just_assigned: true, occupied_by_name: badge.memberName };
                }
                return row;
            });
            const visibleIds = new Set(this.tsWebsiteLeads.map((row) => Number(row.id)));
            this.selectedTsWebsiteLeadIds = (this.selectedTsWebsiteLeadIds || []).filter((id) => visibleIds.has(Number(id)));
            if (d.data.counts) {
                this.tsWebsiteCounts = d.data.counts;
                this.adminWebsiteCounts = {
                    ...this.adminWebsiteCounts,
                    total: d.data.counts.total,
                    unclaimed: d.data.counts.unclaimed,
                    occupied: d.data.counts.occupied,
                };
            }
            this.setPageMeta('tsWebsiteData', d.data.leads, qp);
            if (this.tab === 'telesales_website_data') {
                this.syncBrowserQuery(qp, this.pagination.tsWebsiteData.current_page);
            }
            if (this.canAssignDepartmentMembers() && (!Array.isArray(this.supervisorMembers) || this.supervisorMembers.length === 0)) {
                this.loadSupervisorMembers(this.isPortalAdmin() ? 'tele_sales' : null);
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('tsWebsiteData', false);
        }
    },
    isTsWebsiteLeadSelected(leadId) {
        return (this.selectedTsWebsiteLeadIds || []).includes(Number(leadId));
    },
    toggleTsWebsiteLeadSelection(leadId) {
        const id = Number(leadId);
        if (!id) return;
        if (this.isTsWebsiteLeadSelected(id)) {
            this.selectedTsWebsiteLeadIds = this.selectedTsWebsiteLeadIds.filter((item) => item !== id);
        } else {
            if (this.selectedTsWebsiteLeadIds.length >= 100) {
                this.notify('You can select at most 100 leads at a time.', 'error');
                return;
            }
            this.selectedTsWebsiteLeadIds = [...this.selectedTsWebsiteLeadIds, id];
        }
    },
    isAllVisibleTsWebsiteSelected() {
        if (!Array.isArray(this.tsWebsiteLeads) || this.tsWebsiteLeads.length === 0) return false;
        return this.tsWebsiteLeads.every((row) => this.isTsWebsiteLeadSelected(row.id));
    },
    isSomeVisibleTsWebsiteSelected() {
        if (!Array.isArray(this.tsWebsiteLeads) || this.tsWebsiteLeads.length === 0) return false;
        const selectedCount = this.tsWebsiteLeads.filter((row) => this.isTsWebsiteLeadSelected(row.id)).length;
        return selectedCount > 0 && selectedCount < this.tsWebsiteLeads.length;
    },
    toggleSelectAllVisibleTsWebsite(checked) {
        if (!checked) {
            const visibleIds = new Set((this.tsWebsiteLeads || []).map((row) => Number(row.id)));
            this.selectedTsWebsiteLeadIds = (this.selectedTsWebsiteLeadIds || []).filter((id) => !visibleIds.has(id));
            return;
        }
        const next = new Set((this.selectedTsWebsiteLeadIds || []).map(Number));
        for (const row of this.tsWebsiteLeads || []) {
            if (next.size >= 100) break;
            next.add(Number(row.id));
        }
        this.selectedTsWebsiteLeadIds = Array.from(next);
    },
    clearTsWebsiteSelection() {
        this.selectedTsWebsiteLeadIds = [];
    },
    selectedBulkMember() {
        const id = Number(this.tsWebsiteBulkMemberId || 0);
        if (!id || !Array.isArray(this.supervisorMembers)) return null;
        return this.supervisorMembers.find((m) => Number(m.id) === id) || null;
    },
    selectedBulkMemberActiveCount() {
        const m = this.selectedBulkMember();
        return m ? Number(m.active_projects_count || 0) : 0;
    },
    selectedBulkMemberTooltip() {
        const m = this.selectedBulkMember();
        if (!m) return 'Select a Tele-Sales team member to inspect active lead count';
        return `${m.name} currently has ${Number(m.active_projects_count || 0)} active leads`;
    },
    showBulkMemberWorkloadToast() {
        this.notify(this.selectedBulkMemberTooltip(), 'success');
    },
    async bulkAssignTsWebsiteLeads() {
        const leadIds = (this.selectedTsWebsiteLeadIds || []).map(Number).filter(Boolean);
        const memberId = Number(this.tsWebsiteBulkMemberId || 0);
        if (leadIds.length === 0) {
            this.notify('Select at least one lead first.', 'error');
            return;
        }
        if (!memberId) {
            this.notify('Select a Tele-Sales team member first.', 'error');
            return;
        }
        if (this.tsWebsiteBulkAssigning) return;
        this.tsWebsiteBulkAssigning = true;
        try {
            const res = await this.api('/api/telesales/supervisor/bulk-assign', {
                method: 'POST',
                body: JSON.stringify({
                    lead_ids: leadIds,
                    tele_sales_id: memberId,
                }),
            });
            const assignedIds = new Set((res.data?.lead_ids || leadIds).map(Number));
            const memberName = res.data?.assigned_member?.name || this.selectedBulkMember()?.name || 'Employee';
            const updatedCount = Number(res.data?.updated_count || assignedIds.size);

            const nextLabels = { ...(this.tsBulkAssignedLabels || {}) };
            for (const id of assignedIds) {
                nextLabels[id] = { memberId, memberName };
            }
            this.tsBulkAssignedLabels = nextLabels;

            let newlyOccupied = 0;
            for (const row of this.tsWebsiteLeads || []) {
                if (assignedIds.has(Number(row.id)) && !row.is_occupied) {
                    newlyOccupied++;
                }
            }

            if (this.tsWebsiteFilters.occupancy === 'unclaimed') {
                this.tsWebsiteLeads = (this.tsWebsiteLeads || []).filter((row) => !assignedIds.has(Number(row.id)));
            } else {
                this.tsWebsiteLeads = (this.tsWebsiteLeads || []).map((row) => {
                    if (!assignedIds.has(Number(row.id))) return row;
                    return {
                        ...row,
                        is_occupied: true,
                        occupancy_status: 'occupied',
                        tele_sales_id: memberId,
                        occupied_by_id: memberId,
                        occupied_by_name: memberName,
                        is_claimed_by_me: Number(this.currentUserId) === memberId,
                        just_assigned: true,
                    };
                });
            }

            this.tsWebsiteCounts = {
                ...this.tsWebsiteCounts,
                unclaimed: Math.max(0, Number(this.tsWebsiteCounts.unclaimed || 0) - newlyOccupied),
                occupied: Number(this.tsWebsiteCounts.occupied || 0) + newlyOccupied,
            };

            this.selectedTsWebsiteLeadIds = [];
            for (const id of assignedIds) {
                this.triggerConfirmPulse('bulk_' + id);
            }
            this.notify(res.message || `${updatedCount} new website leads assigned to ${memberName}.`);

            await Promise.all([
                this.loadSupervisorMembers(this.isPortalAdmin() ? 'tele_sales' : null),
                this.loadTsWebsiteData(this.pagination.tsWebsiteData.current_page || 1),
                this.loadTsLeads(1),
            ]);
        } finally {
            this.tsWebsiteBulkAssigning = false;
        }
    },
    async claimTsWebsiteLead(lead) {
        if (!lead?.id || this.claimingWebsiteLeadId === lead.id) return;
        this.claimingWebsiteLeadId = lead.id;
        const prevWebsiteLeads = this.tsWebsiteLeads.map(row => ({ ...row }));
        const prevCounts = { ...this.tsWebsiteCounts };
        const prevTsLeads = this.tsLeads.map(row => ({ ...row }));

        // Optimistic UI update before server round-trip
        const optimisticLead = { ...lead, is_occupied: true, is_claimed_by_me: true, occupied_by_name: 'You' };
        if (this.tsWebsiteFilters.occupancy === 'unclaimed') {
            this.tsWebsiteLeads = this.tsWebsiteLeads.filter(row => row.id !== lead.id);
        } else {
            this.tsWebsiteLeads = this.tsWebsiteLeads.map(row => row.id === lead.id ? optimisticLead : row);
        }
        this.tsWebsiteCounts = {
            ...this.tsWebsiteCounts,
            unclaimed: Math.max(0, Number(this.tsWebsiteCounts.unclaimed || 0) - (lead.is_occupied ? 0 : 1)),
            occupied: Number(this.tsWebsiteCounts.occupied || 0) + (lead.is_occupied ? 0 : 1),
            my_claimed: Number(this.tsWebsiteCounts.my_claimed || 0) + 1,
        };
        this.tsLeads = [optimisticLead, ...this.tsLeads.filter(row => row.id !== lead.id)];

        try {
            const res = await this.api(`/api/telesales/website-data/${lead.id}/claim`, {
                method: 'POST',
                body: JSON.stringify({}),
            });
            const claimed = res.data?.lead;
            if (claimed) {
                this.tsWebsiteLeads = this.tsWebsiteLeads.map(row => row.id === lead.id ? { ...row, ...claimed } : row);
                this.tsLeads = [claimed, ...this.tsLeads.filter(row => row.id !== claimed.id)];
            }
            this.triggerConfirmPulse('claim_' + lead.id);
            this.notify(res.message || 'Lead claimed and moved to Current / My Leads!');
            await Promise.all([
                this.loadTsWebsiteData(this.pagination.tsWebsiteData.current_page || 1),
                this.loadTsLeads(1),
            ]);
        } catch (_) {
            this.tsWebsiteLeads = prevWebsiteLeads;
            this.tsWebsiteCounts = prevCounts;
            this.tsLeads = prevTsLeads;
        } finally {
            this.claimingWebsiteLeadId = null;
        }
    },
    async switchTsTab(nextTsTab) {
        this.tsTab = nextTsTab;
        await this.loadTsLeads(1);
    },
    async loadTsLeads(page = 1) {
        this.setSectionLoading('tsLeads', true);
        try {
            const qp = this.cleanQueryParams({
                tab: this.tsTab || 'current',
                status: this.tsFilters.status,
                pincode: this.tsFilters.pincode,
                search: this.tsFilters.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/leads?${params.toString()}`, { cancelKey: 'tsLeads' });
            this.tsLeads = d.data.leads.data || [];
            for (const l of this.tsLeads) {
                if (this.supervisorAssignSelections['ts_' + l.id] === undefined) {
                    this.supervisorAssignSelections['ts_' + l.id] = l.tele_sales_id ? String(l.tele_sales_id) : '';
                }
            }
            this.setPageMeta('tsLeads', d.data.leads, qp);
            if (this.tab === 'telesales_leads') this.syncBrowserQuery(qp, this.pagination.tsLeads.current_page);
            if (d.data.counts) {
                this.tsCounts = d.data.counts;
                if (d.data.counts.website_unclaimed !== undefined) {
                    this.tsWebsiteCounts = { ...this.tsWebsiteCounts, unclaimed: d.data.counts.website_unclaimed };
                }
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('tsLeads', false);
        }
    },
    async openTsLeadDetail(leadId) {
        this.cancelEdit();
        this.tsDetailModal = { open: true, loading: true, lead: null, perms: {} };
        try {
            const d = await this.api(`/api/telesales/leads/${leadId}`, { cancelKey: 'tsLeadDetail' });
            this.tsDetailModal = { open: true, loading: false, lead: d.data.lead, perms: d.data.edit_permissions || {} };
        } catch (err) {
            this.tsDetailModal.loading = false;
            if (!err?.aborted) {
                this.tsDetailModal.open = false;
            }
        }
    },
    openTsFollowUpModal(lead) {
        this.tsFollowUpModal = {
            open: true,
            lead,
            callback_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
            reason: 'need_time',
            remarks: ''
        };
    },
    async submitTsFollowUp() {
        const m = this.tsFollowUpModal;
        const prevStage = String(m.lead.current_stage || '').toLowerCase();
        const d = await this.api(`/api/telesales/leads/${m.lead.id}/follow-up`, {
            method: 'POST',
            body: JSON.stringify({
                callback_date: m.callback_date,
                reason: m.reason,
                remarks: m.remarks
            })
        });
        this.tsFollowUpModal.open = false;

        if (this.tsTab !== 'follow_up') {
            this.tsLeads = this.tsLeads.filter(x => x.id !== m.lead.id);
        }
        if (prevStage === 'lead') {
            this.tsCounts.current = Math.max(0, Number(this.tsCounts.current || 0) - 1);
            this.tsCounts.follow_up = Number(this.tsCounts.follow_up || 0) + 1;
        } else if (prevStage === 'visit_assigned') {
            this.tsCounts.visit_assigned = Math.max(0, Number(this.tsCounts.visit_assigned || 0) - 1);
            this.tsCounts.follow_up = Number(this.tsCounts.follow_up || 0) + 1;
        }
        if (d.data?.lead) {
            const updatedLead = d.data.lead;
            this.tsFollowUps = [updatedLead, ...this.tsFollowUps.filter(x => x.id !== updatedLead.id)];
        }

        this.notify('Follow-up logged. Lead moved exclusively to the Follow-Up list with Assign Visit re-enabled.');
        const refreshTasks = [this.loadTsLeads()];
        if (this.tab === 'telesales_followups') {
            refreshTasks.push(this.loadTsFollowUps());
        }
        if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === m.lead.id) {
            refreshTasks.push(this.openTsLeadDetail(m.lead.id));
        }
        await Promise.all(refreshTasks);
    },
    openDirectLeadModal() {
        this.directLeadModal = {
            open: true, submitting: false, error: '', errors: {},
            consumer_name: '', phone: '', address: '', city: '', state: 'Delhi', pincode: '',
            whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'residential',
            system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
        };
    },
    async submitDirectLead() {
        const m = this.directLeadModal;
        if (m.submitting) return;
        m.submitting = true;
        m.error = '';
        m.errors = {};
        try {
            const payload = {
                consumer_name: (m.consumer_name || '').trim(),
                phone: (m.phone || '').trim(),
                address: (m.address || '').trim(),
                city: (m.city || '').trim() || null,
                state: (m.state || '').trim() || 'Delhi',
                pincode: (m.pincode || '').trim(),
                whatsapp_location_link: (m.whatsapp_location_link || '').trim() || null,
                capacity_kw: m.capacity_kw === '' || m.capacity_kw === null ? null : Number(m.capacity_kw),
                panel_capacity_wp: m.panel_capacity_wp === '' || m.panel_capacity_wp === null ? null : Number(m.panel_capacity_wp),
                connection_type: m.connection_type || 'residential',
                system_type: m.system_type || 'On-Grid',
                property_type: m.property_type || 'RESIDENTIAL',
                follow_up_remarks: (m.follow_up_remarks || '').trim() || null,
            };
            const d = await this.api('/api/telesales/leads', {
                method: 'POST',
                body: JSON.stringify(payload)
            });
            this.directLeadModal.open = false;
            this.notify(`Lead ${d.data.reference_no || d.data.lead?.reference_no} created!`);
            this.tsTab = 'current';
            await this.loadTsLeads(1);
        } catch (err) {
            m.error = err.message || 'Failed to save lead. Please check your inputs.';
            m.errors = err.errors || {};
        } finally {
            m.submitting = false;
        }
    },
    async loadTsFollowUps(page = 1) {
        this.setSectionLoading('tsFollowUps', true);
        try {
            const qp = this.cleanQueryParams({
                tab: 'follow_up',
                status: this.tsFilters.status,
                pincode: this.tsFilters.pincode,
                search: this.tsFilters.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/leads?${params.toString()}`, { cancelKey: 'tsFollowUps' });
            this.tsFollowUps = d.data.leads.data || [];
            this.setPageMeta('tsFollowUps', d.data.leads, qp);
            if (this.tab === 'telesales_followups') this.syncBrowserQuery(qp, this.pagination.tsFollowUps.current_page);
            if (d.data.counts) {
                this.tsCounts = d.data.counts;
                if (d.data.counts.website_unclaimed !== undefined) {
                    this.tsWebsiteCounts = { ...this.tsWebsiteCounts, unclaimed: d.data.counts.website_unclaimed };
                }
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('tsFollowUps', false);
        }
    },
    async markLeadLost(lead) {
        const prevLeads = this.tsLeads;
        const prevFollowUps = this.tsFollowUps;
        this.tsFollowUps = this.tsFollowUps.filter(x => x.id !== lead.id);
        this.tsLeads = this.tsLeads.filter(x => x.id !== lead.id);
        try {
            await this.api(`/api/leads/${lead.id}`, {
                method: 'PUT',
                body: JSON.stringify({ current_stage: 'lost' })
            });
            this.notify('Lead marked lost.');
            await Promise.all([this.loadTsLeads(), this.loadTsFollowUps()]);
        } catch (_) {
            this.tsLeads = prevLeads;
            this.tsFollowUps = prevFollowUps;
        }
    },
    forwardLeadToSales(lead) {
        if (!lead?.id || this.forwardingLeadId === lead.id) return;
        const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
        const existingDate = this.formatDate(lead.scheduled_visit_date);
        const existingTime = this.toTimeInputValue(lead.scheduled_visit_time);
        this.tsForwardModal = {
            open: true,
            submitting: false,
            error: '',
            lead,
            scheduled_visit_date: existingDate || tomorrow,
            scheduled_visit_time: existingTime || '11:00',
        };
    },
    closeForwardModal() {
        if (this.tsForwardModal?.submitting) return;
        this.tsForwardModal = {
            open: false,
            submitting: false,
            error: '',
            lead: null,
            scheduled_visit_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
            scheduled_visit_time: '11:00',
        };
    },
    async submitForwardToSales() {
        const modal = this.tsForwardModal;
        const lead = modal?.lead;
        if (!lead?.id || modal.submitting || this.forwardingLeadId === lead.id) return;
        const visitDate = String(modal.scheduled_visit_date || '').trim();
        const rawTime = String(modal.scheduled_visit_time || '').trim();
        if (!visitDate || !rawTime) {
            this.tsForwardModal.error = 'Please select both Visit Date and Visit Time before forwarding.';
            return;
        }
        const visitTime = this.formatVisitTimeDisplay(rawTime);
        this.tsForwardModal.submitting = true;
        this.tsForwardModal.error = '';
        this.forwardingLeadId = lead.id;
        const prevLeads = this.tsLeads;
        const prevFollowUps = this.tsFollowUps;
        this.tsLeads = this.tsLeads.filter(x => x.id !== lead.id);
        this.tsFollowUps = this.tsFollowUps.filter(x => x.id !== lead.id);
        try {
            const res = await this.api(`/api/telesales/leads/${lead.id}/forward-to-sales`, {
                method: 'POST',
                body: JSON.stringify({
                    scheduled_visit_date: visitDate,
                    scheduled_visit_time: visitTime,
                })
            });
            this.notify(res.message || 'Lead forwarded to Sales Executive Supervisor!');
            this.tsForwardModal.open = false;
            this.tsForwardModal.lead = null;
            const tasks = [this.loadTsLeads(), this.loadTsFollowUps()];
            if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === lead.id) {
                tasks.push(this.openTsLeadDetail(lead.id));
            }
            await Promise.all(tasks);
        } catch (err) {
            this.tsLeads = prevLeads;
            this.tsFollowUps = prevFollowUps;
            this.tsForwardModal.error = err?.message || 'Unable to forward lead. Please try again.';
        } finally {
            this.tsForwardModal.submitting = false;
            this.forwardingLeadId = null;
        }
    },
    openExcelImportModal() {
        this.tsExcelModal = { open: true, uploading: false, error: '', result: null, fileName: '' };
        if (this.$refs.excelImportInput) {
            this.$refs.excelImportInput.value = '';
        }
    },
    async downloadExcelTemplate() {
        try {
            const headers = {};
            if (this.token) {
                headers['Authorization'] = 'Bearer ' + this.token;
            }
            const res = await fetch('/api/telesales/supervisor/import-template', { headers, credentials: 'same-origin' });
            if (!res.ok) {
                this.notify('Unable to download sample Excel template.', 'error');
                return;
            }
            const blob = await res.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'ztrack_telesales_leads_template.xlsx';
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(url);
        } catch (_) {
            this.notify('Template download failed.', 'error');
        }
    },
    async submitExcelImport(e) {
        const input = e?.target?.querySelector('input[type="file"]');
        const file = input?.files?.[0];
        if (!file) {
            this.tsExcelModal.error = 'Please select an .xlsx, .xls, or .csv spreadsheet.';
            return;
        }
        this.tsExcelModal.uploading = true;
        this.tsExcelModal.error = '';
        this.tsExcelModal.result = null;
        try {
            const fd = new FormData();
            fd.append('file', file);
            const res = await this.api('/api/telesales/supervisor/import-excel', { method: 'POST', body: fd });
            this.tsExcelModal.result = res.data || { imported_count: 0, skipped_count: 0, skipped_reasons: [] };
            this.notify(res.message || 'Excel import finished.');
            await this.loadTsLeads(1);
        } catch (err) {
            this.tsExcelModal.error = err?.message || 'Excel upload failed. Please check headers and format.';
        } finally {
            this.tsExcelModal.uploading = false;
        }
    },
};
