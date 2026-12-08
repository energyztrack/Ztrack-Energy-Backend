export default {
    async loadDocProjects(page = 1) {
        this.setSectionLoading('docProjects', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/documentator/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'docProjects' });
            this.docProjects = d.data.projects.data || [];
            this.docCounts = { active: Number(d.data.projects?.total ?? this.docProjects.length) };
            for (const p of this.docProjects) {
                this.supervisorAssignSelections['doc_' + p.id] = p.documentator_id ? String(p.documentator_id) : '';
            }
            this.setPageMeta('docProjects', d.data.projects, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('docProjects', false);
        }
    },
    async openDocProjectDetail(projectId, pushUrl = true) {
        this.cancelEdit();
        this.docDetailPage = {
            active: true,
            loading: true,
            uploading: false,
            forwarding: false,
            project: null,
            perms: {},
            compiledFileName: '',
            compiledFileSize: ''
        };
        if (pushUrl && window.history?.pushState) {
            window.history.pushState({}, '', `/documentator/projects/${projectId}`);
        }
        try {
            const d = await this.api(`/api/documentator/projects/${projectId}`, { cancelKey: 'docProjectDetail' });
            if (d.data?.project?.id) {
                this.supervisorAssignSelections['doc_detail_' + d.data.project.id] = d.data.project.documentator_id ? String(d.data.project.documentator_id) : '';
            }
            this.docDetailPage = {
                active: true,
                loading: false,
                uploading: false,
                forwarding: false,
                project: d.data.project,
                perms: d.data.edit_permissions || {},
                compiledFileName: '',
                compiledFileSize: ''
            };
        } catch (err) {
            this.docDetailPage.loading = false;
            if (!err?.aborted) {
                this.docDetailPage.active = false;
            }
        }
    },
    closeDocProjectDetail() {
        this.docDetailPage.active = false;
        this.docDetailPage.project = null;
        if (window.history?.pushState && window.location.pathname.startsWith('/documentator/projects/')) {
            window.history.pushState({}, '', '/documentator/projects');
        }
        this.loadDocProjects();
    },
    handleDocPdfSelect(e) {
        const file = e.target?.files?.[0];
        if (!file) {
            this.docDetailPage.compiledFileName = '';
            this.docDetailPage.compiledFileSize = '';
            return;
        }
        this.docDetailPage.compiledFileName = file.name;
        const kb = Math.max(1, Math.round(file.size / 1024));
        this.docDetailPage.compiledFileSize = kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : kb + ' KB';
    },
    async uploadDocumentatorPdf(e, projectId) {
        const fileInput = e.target.querySelector('input[name="documentator_compiled_pdf"]');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            this.notify('Please select a Compiled Compliance PDF file before uploading.', 'error');
            return;
        }
        const fd = new FormData(e.target);
        this.docDetailPage.uploading = true;
        try {
            const res = await this.api(`/api/documentator/projects/${projectId}/upload-pdf`, { method: 'POST', body: fd });
            if (res.data?.project) {
                this.docDetailPage.project = res.data.project;
            }
            this.docDetailPage.compiledFileName = '';
            this.docDetailPage.compiledFileSize = '';
            e.target.reset();
            this.notify('Compliance PDF uploaded & saved! You can now click Submit & Forward to Subsidy Team.');
            await this.loadDocProjects();
        } finally {
            this.docDetailPage.uploading = false;
        }
    },
    async forwardDocumentatorToSubsidy(projectId) {
        this.docDetailPage.forwarding = true;
        try {
            await this.api(`/api/documentator/projects/${projectId}/forward-to-subsidy`, {
                method: 'POST',
                body: JSON.stringify({})
            });
            this.docProjects = this.docProjects.filter(p => p.id !== projectId);
            this.notify('Project forwarded to Subsidy Team!');
            this.closeDocProjectDetail();
        } finally {
            this.docDetailPage.forwarding = false;
        }
    },
    async loadSubProjects(page = 1) {
        this.setSectionLoading('subProjects', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/subsidy/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'subProjects' });
            this.subProjects = d.data.projects.data || [];
            this.subsidyCounts = { active: Number(d.data.projects?.total ?? this.subProjects.length) };
            for (const p of this.subProjects) {
                this.supervisorAssignSelections['sub_' + p.id] = p.subsidy_team_id ? String(p.subsidy_team_id) : '';
            }
            this.setPageMeta('subProjects', d.data.projects, qp);
            const edits = {};
            for (const p of this.subProjects) {
                const s = p.subsidy_and_collection || {};
                const defaultCentralExp = this.defaultCentralSubsidyFor(p);
                const defaultStateExp = this.defaultStateSubsidyFor(p);
                edits[p.id] = {
                    central_app_no: s.central_app_no || '',
                    central_subsidy_status: s.central_subsidy_status === 'subsidy_disbursed' ? 'disbursed' : (s.central_subsidy_status || 'not_processed'),
                    central_expected_amount: s.central_expected_amount ?? defaultCentralExp,
                    central_disbursed_amount: Number(s.central_disbursed_amount || 0) > 0 ? s.central_disbursed_amount : (s.central_expected_amount ?? defaultCentralExp),
                    state_app_no: s.state_app_no || '',
                    state_subsidy_status: s.state_subsidy_status === 'subsidy_disbursed' ? 'disbursed' : (s.state_subsidy_status || 'not_processed'),
                    state_expected_amount: s.state_expected_amount ?? defaultStateExp,
                    state_disbursed_amount: Number(s.state_disbursed_amount || 0) > 0 ? s.state_disbursed_amount : (s.state_expected_amount ?? defaultStateExp),
                };
            }
            this.subEdits = edits;
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('subProjects', false);
        }
    },
    async submitSubsidyForm(projectId) {
        const e = this.subEdits[projectId];
        if (!e) return;
        const payload = {
            central_app_no: e.central_app_no || null,
            central_subsidy_status: e.central_subsidy_status,
            central_expected_amount: Number(e.central_expected_amount || 0),
            state_app_no: e.state_app_no || null,
            state_subsidy_status: e.state_subsidy_status,
            state_expected_amount: Number(e.state_expected_amount || 0),
        };
        if (['disbursed', 'subsidy_reimbursed'].includes(e.central_subsidy_status)) {
            payload.central_disbursed_amount = Number(e.central_disbursed_amount || e.central_expected_amount || 0);
        }
        if (['disbursed', 'subsidy_reimbursed'].includes(e.state_subsidy_status)) {
            payload.state_disbursed_amount = Number(e.state_disbursed_amount || e.state_expected_amount || 0);
        }
        await this.updateSubsidyStatus(projectId, payload);
    },
    async updateSubsidyStatus(projectId, payload) {
        const prevList = this.subProjects.map(p => ({ ...p }));
        // Optimistic tag update
        this.subProjects = this.subProjects.map(p => p.id === projectId ? {
            ...p,
            subsidy_and_collection: { ...(p.subsidy_and_collection || {}), ...payload }
        } : p);
        try {
            const res = await this.api(`/api/subsidy/projects/${projectId}/update-status`, {
                method: 'PATCH',
                body: JSON.stringify(payload)
            });
            this.triggerConfirmPulse('sub_' + projectId);
            if (res.data?.collection_alert_triggered) {
                this.notify('Subsidy Reimbursed! Collection Team alerted with consumer details.');
            } else {
                this.notify('Subsidy status updated (remains in Subsidy Processing queue).');
            }
            await this.loadSubProjects();
        } catch (_) {
            this.subProjects = prevList;
        }
    },
    async loadCollectionProjects(page = 1) {
        this.setSectionLoading('collectionProjects', true);
        try {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/collection/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`, { cancelKey: 'collectionProjects' });
            this.collectionProjects = d.data.projects.data || [];
            this.collectionCounts = { active: Number(d.data.projects?.total ?? this.collectionProjects.length) };
            this.setPageMeta('collectionProjects', d.data.projects, qp);
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('collectionProjects', false);
        }
    },
    async reconcileCollection(projectId, payload = {}) {
        const prev = this.collectionProjects;
        this.collectionProjects = this.collectionProjects.filter(p => p.id !== projectId);
        try {
            await this.api(`/api/collection/projects/${projectId}/reconcile`, {
                method: 'PATCH',
                body: JSON.stringify({
                    central_subsidy_status: 'received',
                    state_subsidy_status: 'received',
                    ...payload
                })
            });
            this.triggerConfirmPulse('col_' + projectId);
            this.notify('Collection received, reconciled & project closed!');
            await this.loadCollectionProjects();
        } catch (_) {
            this.collectionProjects = prev;
        }
    },
};
