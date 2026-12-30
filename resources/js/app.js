import Alpine from 'alpinejs';

function formatInr(amount) {
    return new Intl.NumberFormat('en-IN', {
        maximumFractionDigits: 0,
    }).format(Math.round(amount));
}

function sanitizeInquiryError(status, json = null) {
    if (!status) {
        return 'Unable to reach our server. Please check your internet connection and try again.';
    }
    if (status >= 500) {
        return 'Our inquiry service is temporarily busy. Please try again or call +91 9411226000.';
    }
    if (status === 429) {
        return 'Too many submissions in a short window. Please wait a minute and try again.';
    }
    const techPattern = /(SQLSTATE|PDOException|QueryException|Stack\s*trace|Internal Server Error|<!doctype|<html|\bHTTP\s*[45]\d{2}\b|\bError\s*[45]\d{2}\b)/i;
    const clean = (val) => {
        if (typeof val !== 'string') return '';
        const text = val.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        return !text || techPattern.test(text) ? '' : text;
    };
    const firstErr = json && json.errors ? clean(Object.values(json.errors).flat()[0]) : '';
    const msg = clean(json && json.message && json.message !== 'The given data was invalid.' ? json.message : '');
    if (status === 422) {
        return firstErr || msg || 'Please check the highlighted form fields and try again.';
    }
    return firstErr || msg || 'Unable to register your inquiry. Please verify your details and try again.';
}

function normalizeIndianPhone(raw) {
    const digits = String(raw || '').replace(/\D/g, '');
    if (digits.length === 12 && digits.startsWith('91')) {
        return digits.slice(2);
    }
    if (digits.length === 11 && digits.startsWith('0')) {
        return digits.slice(1);
    }
    return digits;
}

Alpine.data('ztrackInquiryForm', (config = {}) => ({
    submitting: false,
    locating: false,
    locationStatus: '',
    errorMsg: config.initialError || '',
    submittedLead: config.submittedLead || null,
    quoteLockedNotice: false,
    quickCapacities: [2, 3, 5, 8, 10],
    discomOptions: [
        'BSES Rajdhani (BRPL)',
        'BSES Yamuna (BYPL)',
        'Tata Power-DDL (TPDDL)',
        'NDMC / UP DISCOM / Other',
    ],
    selectedDiscom: 'BSES Rajdhani (BRPL)',
    form: {
        consumer_name: config.consumer_name || '',
        phone: config.phone || '',
        address: config.address || '',
        city: config.city || '',
        state: config.state || 'Delhi',
        pincode: config.pincode || '',
        whatsapp_location_link: config.whatsapp_location_link || '',
        latitude: null,
        longitude: null,
        capacity_kw: Number(config.capacity_kw || 3),
        panel_capacity_wp: Number(config.panel_capacity_wp || 550),
        connection_type: config.connection_type || 'residential',
        system_type: config.system_type || 'On-Grid',
        property_type: config.property_type || 'RESIDENTIAL',
        source: 'website_form',
        remark: config.remark || '',
        dpdp_consent: Boolean(config.dpdp_consent || false),
    },

    init() {
        window.addEventListener('ztrack-lock-quote', (event) => {
            const detail = event.detail || {};
            this.submittedLead = null;
            this.errorMsg = '';
            if (detail.capacity_kw) {
                this.form.capacity_kw = Number(detail.capacity_kw);
            }
            if (detail.connection_type) {
                this.form.connection_type = detail.connection_type;
            }
            if (detail.property_type) {
                this.form.property_type = detail.property_type;
            }
            if (detail.system_type) {
                this.form.system_type = detail.system_type;
            }
            if (detail.state) {
                this.form.state = detail.state;
                if (detail.state === 'UP') {
                    this.selectedDiscom = 'NDMC / UP DISCOM / Other';
                } else if (detail.state === 'Delhi' && this.selectedDiscom === 'NDMC / UP DISCOM / Other') {
                    this.selectedDiscom = 'BSES Rajdhani (BRPL)';
                }
            }
            this.quoteLockedNotice = true;
            setTimeout(() => {
                this.quoteLockedNotice = false;
            }, 4500);

            this.$nextTick(() => {
                const target = document.getElementById('quote-section') || document.getElementById('quote-form');
                if (target) {
                    const top = Math.max(0, target.getBoundingClientRect().top + window.scrollY - 88);
                    window.scrollTo({ top, behavior: 'smooth' });
                }
                const nameInput = this.$refs.consumerNameInput;
                if (nameInput) {
                    setTimeout(() => {
                        try {
                            nameInput.focus({ preventScroll: true });
                        } catch (_) {
                            nameInput.focus();
                        }
                    }, 550);
                }
            });
        });

        this.$watch('form.connection_type', (val) => {
            if (val === 'commercial') {
                this.form.property_type = 'COMMERCIAL';
            } else if (val === 'rwa_society') {
                this.form.property_type = 'RWA';
            } else if (val === 'residential') {
                this.form.property_type = 'RESIDENTIAL';
            }
        });
    },

    get numericCapacity() {
        const val = parseFloat(this.form.capacity_kw);
        return Number.isFinite(val) && val > 0 ? val : 0;
    },

    get isPayAfterConnection() {
        return this.numericCapacity > 0 && this.numericCapacity <= 3.0;
    },

    get whatsappQuickChatUrl() {
        const ref = this.submittedLead ? (this.submittedLead.reference_no || this.submittedLead.custom_id || '') : '';
        const kw = this.submittedLead ? this.submittedLead.capacity_kw : this.form.capacity_kw;
        const name = this.submittedLead ? this.submittedLead.consumer_name : this.form.consumer_name;
        const text = `Hello Ztrack Energy, I have submitted a rooftop solar inquiry${ref ? ` (Ref: ${ref})` : ''} for ${kw} kW${name ? ` — ${name}` : ''}. Please share the free site survey schedule.`;
        return `https://wa.me/919411226000?text=${encodeURIComponent(text)}`;
    },

    selectCapacity(kw) {
        this.form.capacity_kw = kw;
    },

    selectDiscom(discom) {
        this.selectedDiscom = discom;
        if (discom.includes('UP DISCOM') && this.form.state === 'Delhi') {
            this.form.state = 'UP';
        } else if (!discom.includes('UP DISCOM') && !discom.includes('Other')) {
            this.form.state = 'Delhi';
        }
    },

    detectLocation() {
        this.errorMsg = '';
        this.locationStatus = '';
        if (!navigator.geolocation) {
            this.errorMsg = 'GPS location is not supported by this browser. Please paste a Google Maps pin URL.';
            return;
        }
        this.locating = true;
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                this.locating = false;
                this.form.latitude = Number(pos.coords.latitude.toFixed(6));
                this.form.longitude = Number(pos.coords.longitude.toFixed(6));
                this.form.whatsapp_location_link = `https://maps.google.com/?q=${this.form.latitude},${this.form.longitude}`;
                this.locationStatus = `GPS coordinates locked (${this.form.latitude}, ${this.form.longitude})`;
            },
            () => {
                this.locating = false;
                this.errorMsg = 'Unable to access GPS location. Allow browser location permission or paste a Google Maps URL.';
            },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    },

    async submitInquiry() {
        this.errorMsg = '';
        const cleanName = String(this.form.consumer_name || '').trim();
        const cleanPhone = normalizeIndianPhone(this.form.phone);
        const cleanPincode = String(this.form.pincode || '').replace(/\D/g, '').slice(0, 6);
        const cleanAddress = String(this.form.address || '').trim();

        if (cleanName.length < 2) {
            this.errorMsg = 'Please enter your full name.';
            this.$nextTick(() => this.$refs.consumerNameInput?.focus());
            return;
        }
        if (!/^[0-9]{10,15}$/.test(cleanPhone)) {
            this.errorMsg = 'Please enter a valid 10-digit Indian mobile number.';
            return;
        }
        if (this.numericCapacity < 0.5 || this.numericCapacity > 1000) {
            this.errorMsg = 'System capacity must be between 0.5 kW and 1000 kW.';
            return;
        }
        const rawWp = this.form.panel_capacity_wp;
        const cleanWp = rawWp === '' || rawWp === null || rawWp === undefined ? 550 : Number(rawWp);
        if (!Number.isInteger(cleanWp) || cleanWp < 100 || cleanWp > 2000) {
            this.errorMsg = 'Panel module wattage must be a whole number between 100 Wp and 2000 Wp.';
            return;
        }
        if (!/^[0-9]{6}$/.test(cleanPincode)) {
            this.errorMsg = 'Please enter a valid 6-digit installation pincode.';
            this.$nextTick(() => this.$refs.pincodeInput?.focus());
            return;
        }
        if (cleanAddress.length < 4) {
            this.errorMsg = 'Please enter your full installation address.';
            return;
        }
        if (!this.form.dpdp_consent) {
            this.errorMsg = 'Please agree to the Terms & Conditions and consent to Ztrack Energy processing your details under the Privacy Policy.';
            this.$nextTick(() => this.$refs.dpdpConsentInput?.focus());
            return;
        }

        const cleanRemark = String(this.form.remark || '').trim();
        const discomTag = this.selectedDiscom ? `[DISCOM: ${this.selectedDiscom}]` : '';
        const prefixedRemark = discomTag
            ? (cleanRemark.startsWith('[DISCOM:') ? cleanRemark : (cleanRemark ? `${discomTag} ${cleanRemark}` : discomTag))
            : cleanRemark;

        const payload = {
            ...this.form,
            consumer_name: cleanName,
            phone: cleanPhone,
            address: cleanAddress,
            pincode: cleanPincode,
            capacity_kw: this.numericCapacity,
            panel_capacity_wp: cleanWp,
            remark: prefixedRemark.slice(0, 2000),
            source: 'website_form',
            dpdp_consent: true,
            dpdp_consent_required: 1,
        };

        this.submitting = true;
        try {
            const res = await fetch('/api/public/inquiry', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify(payload),
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status === false) {
                this.errorMsg = sanitizeInquiryError(res.status, json);
                return;
            }
            const data = json.data || json;
            this.submittedLead = data.lead || {
                reference_no: data.reference_no,
                consumer_name: payload.consumer_name,
                capacity_kw: payload.capacity_kw,
                payment_mode: this.isPayAfterConnection ? 'post_connection' : 'pre_payment',
                payment_mode_label: this.isPayAfterConnection
                    ? 'Pay After Connection (<= 3 kW)'
                    : 'Pre-Payment Required (> 3 kW)',
            };
        } catch (err) {
            this.errorMsg = sanitizeInquiryError(0);
        } finally {
            this.submitting = false;
        }
    },

    resetForm() {
        this.submittedLead = null;
        this.errorMsg = '';
        this.locationStatus = '';
        this.form.consumer_name = '';
        this.form.phone = '';
        this.form.address = '';
        this.form.city = '';
        this.form.pincode = '';
        this.form.whatsapp_location_link = '';
        this.form.latitude = null;
        this.form.longitude = null;
        this.form.remark = '';
        this.selectedDiscom = 'BSES Rajdhani (BRPL)';
        this.form.dpdp_consent = false;
    },
}));

Alpine.data('ztrackSubsidyCalculator', () => ({
    monthlyBill: 3000,
    region: 'delhi',
    segment: 'residential',
    quickBillPresets: [1000, 2000, 3000, 5000, 8000, 15000],

    get recommendedKw() {
        const bill = Number(this.monthlyBill) || 1000;
        if (this.segment === 'commercial') {
            return Math.max(2, Math.round(bill / 1080));
        }
        return Math.max(1, Math.round(bill / 1000));
    },

    get sliderPercent() {
        const min = 1000;
        const max = 15000;
        return Math.max(0, Math.min(100, ((Number(this.monthlyBill) - min) / (max - min)) * 100));
    },

    get monthlyUnits() {
        return Math.round(this.recommendedKw * 120);
    },

    get annualUnits() {
        return Math.round(this.recommendedKw * 1440);
    },

    get tariffPerUnit() {
        return this.segment === 'commercial' ? 9.0 : 7.0;
    },

    get annualSavings() {
        return Math.round(this.annualUnits * this.tariffPerUnit);
    },

    get monthlySavings() {
        return Math.round(this.monthlyUnits * this.tariffPerUnit);
    },

    get centralSubsidy() {
        if (this.segment !== 'residential') return 0;
        const kw = Number(this.recommendedKw);
        if (kw <= 2) return Math.round(kw * 30000);
        if (kw < 3) return Math.round(60000 + (kw - 2) * 18000);
        return 78000;
    },

    get stateSubsidy() {
        if (this.segment !== 'residential') return 0;
        const kw = Number(this.recommendedKw);
        if (this.region === 'delhi') return Math.min(78000, Math.round(kw * 26000));
        return Math.min(30000, Math.round(kw * 15000));
    },

    get totalSubsidy() {
        return this.centralSubsidy + this.stateSubsidy;
    },

    get isFreeDelhi3Kw() {
        return this.segment === 'residential' && this.region === 'delhi' && Number(this.recommendedKw) === 3;
    },

    get grossSystemCost() {
        const kw = Number(this.recommendedKw);
        if (this.segment === 'commercial') {
            return Math.round(kw * 48000);
        }
        if (kw <= 2) return Math.round(kw * 62500);
        if (kw <= 3) return Math.round(kw * 60000);
        if (kw <= 6) return Math.round(kw * 55000);
        if (kw <= 10) return Math.round(kw * 52000);
        return Math.round(kw * 49000);
    },

    get netEffectiveCost() {
        if (this.segment === 'residential' && this.region === 'delhi' && Number(this.recommendedKw) <= 3) {
            return 0;
        }
        return Math.max(0, this.grossSystemCost - this.totalSubsidy);
    },

    get paybackYears() {
        if (this.netEffectiveCost <= 0 || this.annualSavings <= 0) return '0.0';
        return (this.netEffectiveCost / this.annualSavings).toFixed(1);
    },

    get roofSpaceSqFt() {
        return Math.round(this.recommendedKw * 95);
    },

    get isPayAfterConnection() {
        return Number(this.recommendedKw) <= 3.0 && this.segment === 'residential';
    },

    formatInr(val) {
        return formatInr(val);
    },

    lockQuote() {
        const kw = Number(this.recommendedKw);
        window.dispatchEvent(
            new CustomEvent('ztrack-lock-quote', {
                detail: {
                    capacity_kw: kw,
                    state: this.region === 'delhi' ? 'Delhi' : 'UP',
                    property_type: this.segment === 'commercial' ? 'COMMERCIAL' : 'RESIDENTIAL',
                    connection_type: this.segment === 'commercial' ? 'commercial' : 'residential',
                    system_type: 'On-Grid',
                },
            })
        );
    },
}));

Alpine.data('ztrackFaqAccordion', () => ({
    openIndex: 0,
    toggle(index) {
        this.openIndex = this.openIndex === index ? null : index;
    },
}));

Alpine.data('ztrackProjectsFilter', () => ({
    activeCategory: 'all',
    categories: [
        { id: 'all', label: 'All' },
        { id: 'residential', label: 'Residential Rooftop' },
        { id: 'commercial', label: 'Commercial & Industrial' },
        { id: 'hybrid', label: 'Hybrid Systems' },
    ],
    matches(category) {
        return this.activeCategory === 'all' || this.activeCategory === category;
    },
}));

const COOKIE_CONSENT_KEY = 'ztrack_cookie_consent';

function readCookie(name) {
    try {
        const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    } catch (_) {
        return null;
    }
}

function getCookieConsent() {
    try {
        const stored = window.localStorage.getItem(COOKIE_CONSENT_KEY);
        if (stored === 'all' || stored === 'essential') {
            return stored;
        }
    } catch (_) {
        // Ignore storage restrictions
    }
    const cookieVal = readCookie(COOKIE_CONSENT_KEY);
    return cookieVal === 'all' || cookieVal === 'essential' ? cookieVal : null;
}

function saveCookieConsent(value) {
    try {
        window.localStorage.setItem(COOKIE_CONSENT_KEY, value);
    } catch (_) {
        // Ignore storage restrictions
    }
    try {
        const secureFlag = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${COOKIE_CONSENT_KEY}=${encodeURIComponent(value)}; path=/; max-age=15552000; SameSite=Lax${secureFlag}`;
    } catch (_) {
        // Ignore cookie write errors
    }
}

function clearCookieConsent() {
    try {
        window.localStorage.removeItem(COOKIE_CONSENT_KEY);
    } catch (_) {
        // Ignore storage restrictions
    }
    try {
        document.cookie = `${COOKIE_CONSENT_KEY}=; path=/; max-age=0; SameSite=Lax`;
    } catch (_) {
        // Ignore cookie write errors
    }
}

Alpine.data('ztrackCookieConsent', () => ({
    visible: false,
    init() {
        this.visible = getCookieConsent() === null;
        window.addEventListener('ztrack-open-cookie-banner', () => {
            this.visible = true;
        });
    },
    acceptAll() {
        saveCookieConsent('all');
        this.visible = false;
        window.dispatchEvent(new CustomEvent('ztrack-cookie-updated', { detail: 'all' }));
        import('./portal/rum.js').then(m => m.scheduleWebVitalsRum()).catch(() => {});
    },
    acceptEssential() {
        saveCookieConsent('essential');
        this.visible = false;
        window.dispatchEvent(new CustomEvent('ztrack-cookie-updated', { detail: 'essential' }));
    },
}));

Alpine.data('ztrackCookiePreferences', () => ({
    currentPref: getCookieConsent(),
    resetConfirmed: false,
    init() {
        window.addEventListener('ztrack-cookie-updated', (e) => {
            this.currentPref = e.detail || getCookieConsent();
            this.resetConfirmed = false;
        });
    },
    get preferenceLabel() {
        if (this.currentPref === 'all') return 'Accept All (Essential + Performance Telemetry)';
        if (this.currentPref === 'essential') return 'Essential Only';
        return 'Not yet selected';
    },
    resetPreferences() {
        clearCookieConsent();
        this.currentPref = null;
        this.resetConfirmed = true;
        window.dispatchEvent(new CustomEvent('ztrack-open-cookie-banner'));
    },
}));

Alpine.data('ztrackMapEmbed', () => ({
    loaded: false,
    loadMap() {
        this.loaded = true;
    },
}));

Alpine.data('ztrackComplaintPage', () => ({
    submitting: false,
    tracking: false,
    formError: '',
    trackError: '',
    attachmentFile: null,
    attachmentLabel: '',
    submittedTicket: null,
    trackQuery: '',
    trackedTickets: [],
    form: {
        consumer_name: '',
        phone: '',
        ca_number: '',
        address: '',
        pincode: '',
        category: 'generation_issue',
        description: '',
        dpdp_consent: false,
    },

    onFileChange(event) {
        const file = event.target?.files?.[0] || null;
        this.formError = '';
        if (!file) {
            this.attachmentFile = null;
            this.attachmentLabel = '';
            return;
        }
        if (file.size > 15 * 1024 * 1024) {
            this.formError = 'Attachment must be 15 MB or smaller.';
            event.target.value = '';
            this.attachmentFile = null;
            this.attachmentLabel = '';
            return;
        }
        this.attachmentFile = file;
        const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
        this.attachmentLabel = `Attached: ${file.name} (${sizeMb} MB)`;
    },

    async submitComplaint() {
        this.formError = '';
        const cleanPhone = normalizeIndianPhone(this.form.phone);
        const cleanPin = String(this.form.pincode || '').replace(/\D/g, '').slice(0, 6);

        if (String(this.form.consumer_name || '').trim().length < 2) {
            this.formError = 'Please enter your full name.';
            return;
        }
        if (!/^[0-9]{10,15}$/.test(cleanPhone)) {
            this.formError = 'Please enter a valid 10-digit mobile number.';
            return;
        }
        if (!/^[0-9]{6}$/.test(cleanPin)) {
            this.formError = 'Please enter a valid 6-digit pincode.';
            return;
        }
        if (String(this.form.address || '').trim().length < 4) {
            this.formError = 'Please enter your site address.';
            return;
        }
        if (String(this.form.description || '').trim().length < 10) {
            this.formError = 'Please describe your complaint in at least 10 characters.';
            return;
        }
        if (!this.form.dpdp_consent) {
            this.formError = 'Please agree to the privacy consent checkbox before submitting.';
            return;
        }

        const fd = new FormData();
        fd.append('consumer_name', String(this.form.consumer_name).trim());
        fd.append('phone', cleanPhone);
        if (String(this.form.ca_number || '').trim()) {
            fd.append('ca_number', String(this.form.ca_number).trim());
        }
        fd.append('address', String(this.form.address).trim());
        fd.append('pincode', cleanPin);
        fd.append('category', this.form.category);
        fd.append('description', String(this.form.description).trim());
        fd.append('dpdp_consent', '1');
        if (this.attachmentFile) {
            fd.append('attachment', this.attachmentFile);
        }

        this.submitting = true;
        try {
            const res = await fetch('/api/public/complaints', {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: fd,
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status === false) {
                this.formError = sanitizeInquiryError(res.status, json);
                return;
            }
            const data = json.data || json;
            this.submittedTicket = data.complaint || {
                complaint_code: data.complaint_code,
                consumer_name: this.form.consumer_name,
                category_label: this.form.category,
                status_label: 'Open',
            };
        } catch (_) {
            this.formError = sanitizeInquiryError(0);
        } finally {
            this.submitting = false;
        }
    },

    async trackByCode(code) {
        this.trackQuery = code || '';
        await this.trackComplaint();
    },

    async trackComplaint() {
        this.trackError = '';
        const q = String(this.trackQuery || '').trim();
        if (!q) {
            this.trackError = 'Enter a Complaint Ticket ID or Mobile Number.';
            return;
        }
        this.tracking = true;
        try {
            const res = await fetch(`/api/public/complaints/track?query=${encodeURIComponent(q)}`, {
                headers: { Accept: 'application/json' },
            });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status === false) {
                this.trackedTickets = [];
                this.trackError = json.message || 'No matching complaint ticket found.';
                return;
            }
            this.trackedTickets = json.data?.complaints || [];
        } catch (_) {
            this.trackError = sanitizeInquiryError(0);
        } finally {
            this.tracking = false;
        }
    },

    resetForm() {
        this.submittedTicket = null;
        this.formError = '';
        this.attachmentFile = null;
        this.attachmentLabel = '';
        if (this.$refs.attachmentInput) {
            this.$refs.attachmentInput.value = '';
        }
        this.form = {
            consumer_name: '',
            phone: '',
            ca_number: '',
            address: '',
            pincode: '',
            category: 'generation_issue',
            description: '',
            dpdp_consent: false,
        };
    },
}));

Alpine.start();
if (getCookieConsent() === 'all') {
    import('./portal/rum.js').then(m => m.scheduleWebVitalsRum()).catch(() => {});
}
