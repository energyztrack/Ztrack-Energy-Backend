export default {
    async loadManagerProjects(page = 1) {
        this.setSectionLoading('managerProjects', true);
        try {
            const qp = this.cleanQueryParams({
                tab: this.managerTab,
                search: this.managerFilters.search,
                pincode: this.managerFilters.pincode,
                per_page: 25,
            });
            const [d] = await Promise.all([
                this.api(`/api/manager/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'managerProjects' }),
                this.loadManagerAvailableInstallers().catch(() => null),
            ]);
            this.managerProjects = d.data.projects.data || [];
            const nextSelections = { ...this.managerQuickInstallerSelections };
            for (const p of this.managerProjects) {
                nextSelections[p.id] = p.installer_id ? String(p.installer_id) : '';
            }
            this.managerQuickInstallerSelections = nextSelections;
            if (d.data.counts) this.managerCounts = d.data.counts;
            this.setPageMeta('managerProjects', d.data.projects, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('managerProjects', false);
        }
    },
    async quickAssignManagerInstaller(projectId) {
        const installerId = this.managerQuickInstallerSelections[projectId];
        if (!installerId) {
            this.notify('Select an Installer first.', 'error');
            return;
        }
        this.managerQuickAssigningId = projectId;
        try {
            const res = await this.api(`/api/manager/projects/${projectId}/assign-installer`, {
                method: 'POST',
                body: JSON.stringify({ installer_id: Number(installerId) })
            });
            this.triggerConfirmPulse('mgr_' + projectId);
            this.notify(res.message || 'Installer assigned!');
            await this.loadManagerProjects(this.pagination.managerProjects.current_page || 1);
        } finally {
            this.managerQuickAssigningId = null;
        }
    },
    async openManagerProjectDetail(projectId, pushUrl = true) {
        this.managerDetailPage = { active: true, loading: true, issuing: false, dispatching: false, data: null };
        this.managerInventoryRows = [{ inventory_item_id: '', quantity_used: 1 }];
        this.managerSelectedInstallerId = '';
        this.managerDispatchRemarks = '';
        if (pushUrl && window.history?.pushState) {
            window.history.pushState({}, '', `/manager/projects/${projectId}`);
        }
        try {
            const existingRow = (this.managerProjects || []).find(p => Number(p.id) === Number(projectId));
            const knownPincode = existingRow?.lead?.pincode || null;
            const [d] = await Promise.all([
                this.api(`/api/manager/projects/${projectId}`, { cancelKey: 'managerProjectDetail' }),
                this.loadManagerAvailableInstallers(knownPincode).catch(() => null),
            ]);
            const data = d.data || {};
            data.inventory_issue_entries = (data.inventory_issue_entries || []).map(e => ({ ...e, _editQty: e.quantity_used }));
            this.managerDetailPage.data = data;
            if (data.project?.installer_id) {
                this.managerSelectedInstallerId = String(data.project.installer_id);
            }
            if (data.consumer_details?.pincode && data.consumer_details.pincode !== knownPincode) {
                await this.loadManagerAvailableInstallers(data.consumer_details.pincode);
            }
        } catch (err) {
            if (!err?.aborted) {
                this.managerDetailPage.active = false;
            }
        } finally {
            this.managerDetailPage.loading = false;
        }
    },
    closeManagerProjectDetail() {
        this.managerDetailPage.active = false;
        this.managerDetailPage.data = null;
        if (window.history?.pushState && window.location.pathname.startsWith('/manager/projects/')) {
            window.history.pushState({}, '', '/manager/projects');
        }
        this.loadManagerProjects();
    },
    async loadManagerAvailableInstallers(pincode = null) {
        const qs = pincode ? `?pincode=${encodeURIComponent(pincode)}` : '';
        const d = await this.api(`/api/manager/installers/available${qs}`, { cancelKey: 'managerInstallers' });
        this.managerAvailableInstallers = d.data?.installers || [];
    },
    addManagerInvRow() {
        this.managerInventoryRows.push({ inventory_item_id: '', quantity_used: 1 });
    },
    removeManagerInvRow(idx) {
        if (this.managerInventoryRows.length > 1) {
            this.managerInventoryRows.splice(idx, 1);
        }
    },
    async submitManagerInventoryBatch() {
        const projectId = this.managerDetailPage.data?.project?.id;
        if (!projectId) return;
        const items = this.managerInventoryRows
            .filter(r => r.inventory_item_id && Number(r.quantity_used) > 0)
            .map(r => ({ inventory_item_id: Number(r.inventory_item_id), quantity_used: Number(r.quantity_used) }));
        if (items.length === 0) {
            this.notify('Select at least one SKU and quantity.', 'error');
            return;
        }
        this.managerDetailPage.issuing = true;
        try {
            const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities`, {
                method: 'POST',
                body: JSON.stringify({ items })
            });
            this.applyManagerInvSummary(res.data);
            this.managerInventoryRows = [{ inventory_item_id: '', quantity_used: 1 }];
            this.notify('Materials issued & warehouse stock deducted.');
            await this.loadManagerProjects();
        } finally {
            this.managerDetailPage.issuing = false;
        }
    },
    async updateManagerInvTx(entry) {
        const projectId = this.managerDetailPage.data?.project?.id;
        if (!projectId || !entry?.transaction_id) return;
        const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities/${entry.transaction_id}`, {
            method: 'PUT',
            body: JSON.stringify({ quantity_used: Number(entry._editQty || entry.quantity_used) })
        });
        this.applyManagerInvSummary(res.data);
        this.notify('Issued quantity updated.');
    },
    async deleteManagerInvTx(entry) {
        const projectId = this.managerDetailPage.data?.project?.id;
        if (!projectId || !entry?.transaction_id) return;
        const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities/${entry.transaction_id}`, {
            method: 'DELETE'
        });
        this.applyManagerInvSummary(res.data);
        this.notify('Material removed & warehouse stock restored.');
    },
    applyManagerInvSummary(data) {
        if (!this.managerDetailPage.data || !data) return;
        this.managerDetailPage.data.inventory_quantities_taken = data.inventory_quantities_taken || [];
        this.managerDetailPage.data.inventory_issue_entries = (data.inventory_issue_entries || []).map(e => ({ ...e, _editQty: e.quantity_used }));
        this.managerDetailPage.data.solar_panel_quantity_taken = data.solar_panel_quantity_taken || 0;
        this.managerDetailPage.data.solar_inverter_quantity_taken = data.solar_inverter_quantity_taken || 0;
        this.managerDetailPage.data.data_logger_quantity_taken = data.data_logger_quantity_taken || 0;
        if (data.available_inventory_skus) {
            this.managerDetailPage.data.available_inventory_skus = data.available_inventory_skus;
        }
    },
    async assignManagerInstaller() {
        const projectId = this.managerDetailPage.data?.project?.id;
        if (!projectId || !this.managerSelectedInstallerId) {
            this.notify('Select an Installer team first.', 'error');
            return;
        }
        const isReassign = this.managerDetailPage.data?.project?.current_stage === 'installers_onsite';
        this.managerDetailPage.dispatching = true;
        try {
            await this.api(`/api/manager/projects/${projectId}/assign-installer`, {
                method: 'POST',
                body: JSON.stringify({
                    installer_id: Number(this.managerSelectedInstallerId),
                    remarks: this.managerDispatchRemarks || null
                })
            });
            this.notify(isReassign ? 'Installer reassigned on ongoing installation!' : 'Installer assigned and project dispatched!');
            this.closeManagerProjectDetail();
        } finally {
            this.managerDetailPage.dispatching = false;
        }
    },
    async loadComplaints(page = 1) {
        this.setSectionLoading('complaints', true);
        try {
            const qp = this.cleanQueryParams({
                status: this.complaintFilters.status,
                search: this.complaintFilters.search,
                per_page: 25,
            });
            const [d] = await Promise.all([
                this.api(`/api/manager/complaints?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'managerComplaints' }),
                this.loadManagerAvailableInstallers().catch(() => null),
            ]);
            const rows = d.data?.complaints?.data || [];
            this.complaints = rows;
            const nextEdits = {};
            const nextInst = {};
            for (const row of rows) {
                nextEdits[row.id] = {
                    status: row.status || 'open',
                    resolution_notes: row.resolution_notes || '',
                };
                nextInst[row.id] = row.assigned_installer_id ? String(row.assigned_installer_id) : '';
            }
            this.complaintEdits = nextEdits;
            this.complaintInstallerSelections = nextInst;
            if (d.data?.counts) {
                this.complaintCounts = d.data.counts;
            }
            this.setPageMeta('complaints', d.data.complaints, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('complaints', false);
        }
    },
    async assignComplaintInstaller(complaintId) {
        const installerId = this.complaintInstallerSelections[complaintId];
        if (!installerId) {
            this.notify('Select a Field Installer first.', 'error');
            return;
        }
        this.complaintBusyId = 'assign_' + complaintId;
        try {
            const res = await this.api(`/api/manager/complaints/${complaintId}/assign-installer`, {
                method: 'POST',
                body: JSON.stringify({ installer_id: Number(installerId) }),
            });
            this.triggerConfirmPulse('complaint_' + complaintId);
            this.notify(res.message || 'Field Installer assigned!');
            await this.loadComplaints(this.pagination.complaints.current_page || 1);
        } finally {
            this.complaintBusyId = '';
        }
    },
    async updateComplaintTicket(complaintId) {
        const edit = this.complaintEdits[complaintId] || {};
        this.complaintBusyId = 'update_' + complaintId;
        try {
            const res = await this.api(`/api/manager/complaints/${complaintId}`, {
                method: 'PATCH',
                body: JSON.stringify({
                    status: edit.status,
                    resolution_notes: edit.resolution_notes || null,
                }),
            });
            this.triggerConfirmPulse('complaint_' + complaintId);
            this.notify(res.message || 'Complaint status updated!');
            await this.loadComplaints(this.pagination.complaints.current_page || 1);
        } finally {
            this.complaintBusyId = '';
        }
    },
};
