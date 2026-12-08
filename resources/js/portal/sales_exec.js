export default {
    async loadSalesVisits(page = 1) {
        this.setSectionLoading('seVisits', true);
        try {
            const qp = this.cleanQueryParams({
                tab: 'assigned',
                pincode: this.seFilters.pincode,
                date: this.seFilters.date,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const [d, f] = await Promise.all([
                this.api(`/api/executive/visits?${params.toString()}`, { cancelKey: 'salesVisits' }),
                this.assessmentFormDefs.length > 0
                    ? Promise.resolve({ data: { form_definitions: this.assessmentFormDefs } })
                    : this.api('/api/form-definitions?form_name=site_assessment_form', { cancelKey: 'salesFormDefs' }).catch(() => ({ data: { form_definitions: [] } }))
            ]);
            this.seVisitsGrouped = d.data.grouped_by_pincode || [];
            const today = new Date().toISOString().slice(0, 10);
            for (const g of this.seVisitsGrouped) {
                for (const v of (g.visits || [])) {
                    this.supervisorAssignSelections['se_' + v.id] = v.sales_executive_id ? String(v.sales_executive_id) : '';
                    if (!this.supervisorVisitDates['se_' + v.id]) {
                        this.supervisorVisitDates['se_' + v.id] = v.scheduled_visit_date ? String(v.scheduled_visit_date).slice(0, 10) : today;
                    }
                    if (!this.supervisorVisitTimes['se_' + v.id] && v.scheduled_visit_time) {
                        this.supervisorVisitTimes['se_' + v.id] = String(v.scheduled_visit_time).slice(0, 5);
                    }
                }
            }
            this.setPageMeta('seVisits', d.data.pagination || { current_page: page, last_page: 1, total: d.data.total_visits || 0, per_page: 25 }, qp);
            if (this.tab === 'sales_visits' && !this.seVisitPage.active) this.syncBrowserQuery(qp, this.pagination.seVisits.current_page);
            if (d.data.counts) {
                this.seCounts = d.data.counts;
            }
            this.assessmentFormDefs = f.data.form_definitions || [];
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('seVisits', false);
        }
    },
    async loadSalesFollowUps(page = 1) {
        this.setSectionLoading('seFollowUps', true);
        try {
            const qp = this.cleanQueryParams({
                tab: 'follow_up',
                pincode: this.seFilters.pincode,
                date: this.seFilters.date,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/executive/visits?${params.toString()}`, { cancelKey: 'salesFollowUps' });
            this.seFollowUpLeads = d.data.visits || [];
            this.setPageMeta('seFollowUps', d.data.pagination || { current_page: page, last_page: 1, total: d.data.total_visits || 0, per_page: 25 }, qp);
            if (this.tab === 'sales_followups') this.syncBrowserQuery(qp, this.pagination.seFollowUps.current_page);
            if (d.data.counts) {
                this.seCounts = d.data.counts;
            }
        } catch (err) {
            if (!err?.aborted) throw err;
        } finally {
            this.setSectionLoading('seFollowUps', false);
        }
    },
    async openSeVisitPage(leadId, pushUrl = true) {
        this.cancelEdit();
        this.seVisitPage = {
            active: true,
            loading: true,
            submitting: false,
            visit: null,
            has_site_assessment: false,
            has_vendor_agreement: false,
            perms: {}
        };
        if (pushUrl && window.history?.pushState) {
            window.history.pushState({}, '', `/executive/visits/${leadId}`);
        }
        try {
            const [visitRes, formRes] = await Promise.all([
                this.api(`/api/executive/visits/${leadId}`, { cancelKey: 'salesVisitDetail' }),
                this.assessmentFormDefs.length > 0
                    ? Promise.resolve({ data: { form_definitions: this.assessmentFormDefs } })
                    : this.api('/api/form-definitions?form_name=site_assessment_form', { cancelKey: 'salesFormDefs' }).catch(() => ({ data: { form_definitions: [] } }))
            ]);
            const lead = visitRes.data.visit;
            this.supervisorAssignSelections['se_detail_' + lead.id] = lead.sales_executive_id ? String(lead.sales_executive_id) : '';
            this.supervisorVisitDates['se_detail_' + lead.id] = lead.scheduled_visit_date
                ? String(lead.scheduled_visit_date).slice(0, 10)
                : new Date().toISOString().slice(0, 10);
            this.supervisorVisitTimes['se_detail_' + lead.id] = lead.scheduled_visit_time
                ? String(lead.scheduled_visit_time).slice(0, 5)
                : '';
            this.assessmentFormDefs = formRes.data.form_definitions || [];
            const hasSiteAssessment = Boolean(visitRes.data.has_site_assessment ?? lead?.has_site_assessment);
            const hasVendorAgreement = Boolean(visitRes.data.has_vendor_agreement ?? lead?.has_vendor_agreement);
            const savedAssessment = lead?.site_assessment || {};
            const savedOnsite = savedAssessment?.onsite_consumer_json || {};

            this.installModal = {
                open: false,
                lead,
                latitude: '28.5355',
                longitude: '77.3910',
                site_consumer_name: savedOnsite.site_consumer_name || lead.consumer_name || '',
                site_phone: savedOnsite.site_phone || lead.phone || '',
                site_address: savedOnsite.site_address || lead.address || '',
                site_connection_type: savedOnsite.site_connection_type || lead.connection_type || 'residential',
                date_of_dev_done: savedAssessment.date_of_dev_done ? String(savedAssessment.date_of_dev_done).slice(0, 10) : new Date().toISOString().slice(0, 10),
                client_name: savedAssessment.client_name || lead.consumer_name || '',
                ca_number: savedAssessment.ca_number || lead.ca_number || '',
                state_name: savedAssessment.state_name || lead.state || 'Delhi',
                location: savedAssessment.location || lead.address || '',
                roof_type: savedAssessment.roof_type || 'rcc_flat',
                no_of_floors: savedAssessment.no_of_floors || 1,
                project_capacity: savedAssessment.project_capacity || lead.capacity_kw || 3,
                no_of_modules: savedAssessment.no_of_modules || 6,
                module_wp: savedAssessment.module_wp || lead.panel_capacity_wp || 550,
                inverter_capacity: savedAssessment.inverter_capacity || ((lead.capacity_kw || 3) + ' kW'),
                inverter_make: savedAssessment.inverter_make || 'Sungrow',
                module_make: savedAssessment.module_make || 'Tata Power Solar',
                rcc_slab_thickness: savedAssessment.rcc_slab_thickness || '',
                ac_cable_length: savedAssessment.ac_cable_length || '',
                dc_cable_length: savedAssessment.dc_cable_length || '',
                conduit_length: savedAssessment.conduit_length || '',
                earthing_cable_length: savedAssessment.earthing_cable_length || '',
                existing_battery_dg: savedAssessment.existing_battery_dg || '',
                la_cable_length: savedAssessment.la_cable_length || '',
                metallic_shed_tilt: savedAssessment.metallic_shed_tilt || '',
                shed_structure_type: savedAssessment.shed_structure_type || '',
                shed_tilt_direction: savedAssessment.shed_tilt_direction || '',
                structure_type_rcc: savedAssessment.structure_type_rcc || '',
                overhang_possibility: savedAssessment.overhang_possibility || '',
                structure_height: savedAssessment.structure_height || '',
                solar_consultant: savedAssessment.solar_consultant || '',
                project_coordinator: savedAssessment.project_coordinator || '',
                remark_details: savedAssessment.remark_details || '',
                custom_fields: savedAssessment.custom_fields_json || {}
            };

            this.seVisitPage = {
                active: true,
                loading: false,
                submitting: false,
                visit: lead,
                has_site_assessment: hasSiteAssessment,
                has_vendor_agreement: hasVendorAgreement,
                perms: visitRes.data.edit_permissions || {}
            };

            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(p => {
                    this.installModal.latitude = p.coords.latitude.toFixed(6);
                    this.installModal.longitude = p.coords.longitude.toFixed(6);
                });
            }

            if (hasSiteAssessment && !hasVendorAgreement) {
                this.$nextTick(() => this.initSignaturePad());
            }
        } catch (err) {
            this.seVisitPage.loading = false;
            if (!err?.aborted) {
                this.seVisitPage.active = false;
            }
        }
    },
    closeSeVisitPage() {
        this.seVisitPage.active = false;
        this.seVisitPage.visit = null;
        if (window.history?.pushState && window.location.pathname.startsWith('/executive/visits/')) {
            window.history.pushState({}, '', '/executive/visits');
        }
        this.loadSalesVisits();
    },
    openSelfieModal(lead) {
        this.selfieModal = { open: true, lead, latitude: '28.5355', longitude: '77.3910' };
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(p => {
                this.selfieModal.latitude = p.coords.latitude.toFixed(6);
                this.selfieModal.longitude = p.coords.longitude.toFixed(6);
            });
        }
    },
    async submitSelfie(e) {
        const fd = new FormData(e.target);
        const leadId = this.selfieModal.lead.id;
        await this.api(`/api/executive/visits/${leadId}/validate-selfie`, { method: 'POST', body: fd });
        this.selfieModal.open = false;
        this.notify('GPS Selfie captured and stamped on R2!');
        const refresh = [this.loadSalesVisits()];
        if (this.seVisitPage.active && this.seVisitPage.visit?.id === leadId) {
            refresh.push(this.openSeVisitPage(leadId, false));
        }
        await Promise.all(refresh);
    },
    openRevertModal(lead) {
        this.revertModal = { open: true, lead, callback_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10), reason: 'need_time', remarks: '' };
    },
    async submitRevert() {
        const leadId = this.revertModal.lead.id;
        const res = await this.api(`/api/executive/visits/${leadId}/follow-up`, {
            method: 'POST',
            body: JSON.stringify({
                callback_date: this.revertModal.callback_date,
                reason: this.revertModal.reason,
                remarks: this.revertModal.remarks
            })
        });
        this.revertModal.open = false;

        this.seVisitsGrouped = this.seVisitsGrouped
            .map(group => {
                const remaining = (group.visits || []).filter(v => v.id !== leadId);
                return { ...group, visits: remaining, count: remaining.length };
            })
            .filter(group => group.count > 0);
        this.seCounts.assigned = Math.max(0, Number(this.seCounts.assigned || 0) - 1);
        this.seCounts.follow_up = Number(this.seCounts.follow_up || 0) + 1;
        if (res.data?.lead) {
            this.seFollowUpLeads = [res.data.lead, ...this.seFollowUpLeads.filter(x => x.id !== leadId)];
        }

        this.notify('Lead postponed and reverted to Tele-Sales for follow-up');
        if (this.seVisitPage.active && this.seVisitPage.visit?.id === leadId) {
            this.closeSeVisitPage();
        } else {
            await this.loadSalesVisits();
        }
    },
    initSignaturePad() {
        const canvas = this.$refs.sigCanvas;
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        let drawing = false;
        const pos = (ev) => {
            const rect = canvas.getBoundingClientRect();
            const clientX = ev.touches ? ev.touches[0].clientX : ev.clientX;
            const clientY = ev.touches ? ev.touches[0].clientY : ev.clientY;
            return { x: clientX - rect.left, y: clientY - rect.top };
        };
        canvas.onmousedown = canvas.ontouchstart = (ev) => { drawing = true; const p = pos(ev); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
        canvas.onmousemove = canvas.ontouchmove = (ev) => { if (!drawing) return; ev.preventDefault(); const p = pos(ev); ctx.lineWidth = 2; ctx.strokeStyle = '#0f172a'; ctx.lineTo(p.x, p.y); ctx.stroke(); };
        canvas.onmouseup = canvas.ontouchend = () => { drawing = false; };
    },
    clearSignaturePad() {
        const canvas = this.$refs.sigCanvas;
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
    },
    async submitSiteAssessmentStep1(e) {
        const leadId = this.seVisitPage.visit?.id;
        if (!leadId) return;
        const fd = new FormData(e.target);
        if (Object.keys(this.installModal.custom_fields || {}).length > 0) {
            fd.set('custom_fields_json', JSON.stringify(this.installModal.custom_fields));
        }
        this.seVisitPage.submitting = true;
        try {
            const d = await this.api(`/api/executive/visits/${leadId}/submit-assessment`, { method: 'POST', body: fd });
            if (d.data.site_assessment_submitted) {
                this.seVisitPage.has_site_assessment = true;
                this.seVisitPage.visit = {
                    ...this.seVisitPage.visit,
                    has_site_assessment: true,
                    site_assessment: d.data.site_assessment_form
                };
                this.triggerConfirmPulse('step2_unlock');
                this.notify('Step 1 Completed! Vendor-Customer Agreement Form (Step 2) is now unlocked.');
                this.$nextTick(() => this.initSignaturePad());
                await this.loadSalesVisits();
            }
        } finally {
            this.seVisitPage.submitting = false;
        }
    },
    async submitVendorAgreementStep2(e) {
        const leadId = this.seVisitPage.visit?.id;
        if (!leadId) return;
        const fd = new FormData(e.target);
        const sigInput = e.target.querySelector('input[name="consumer_signature_image"]');
        const hasSigFile = sigInput && sigInput.files && sigInput.files.length > 0;
        const canvas = this.$refs.sigCanvas;
        if (!hasSigFile && canvas) {
            fd.set('consumer_signature_base64', canvas.toDataURL('image/png'));
        }
        this.seVisitPage.submitting = true;
        try {
            const d = await this.api(`/api/executive/visits/${leadId}/submit-agreement`, { method: 'POST', body: fd });
            this.seVisitPage.has_vendor_agreement = true;
            this.seVisitPage.visit = {
                ...this.seVisitPage.visit,
                has_vendor_agreement: true,
                project: d.data.project,
                kyc_documents: d.data.kyc_documents
            };
            this.notify(`Project ${d.data.project?.project_code || ''} submitted for Manager review!`);
            await this.loadSalesVisits();
        } finally {
            this.seVisitPage.submitting = false;
        }
    },
};
