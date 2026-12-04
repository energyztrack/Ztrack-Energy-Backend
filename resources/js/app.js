import Alpine from 'alpinejs';

window.Alpine = Alpine;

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

        const payload = {
            ...this.form,
            consumer_name: cleanName,
            phone: cleanPhone,
            address: cleanAddress,
            pincode: cleanPincode,
            capacity_kw: this.numericCapacity,
            panel_capacity_wp: cleanWp,
            source: 'website_form',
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
    },
}));

Alpine.data('ztrackSubsidyCalculator', () => ({
    monthlyBill: 3000,
    region: 'delhi',
    segment: 'residential',
    quickBillPresets: [1500, 3000, 5000, 8000, 15000],

    get recommendedKw() {
        const bill = Number(this.monthlyBill) || 1500;
        if (this.segment === 'commercial') {
            return Math.max(2, Math.round(bill / 1080));
        }
        return Math.max(2, Math.round(bill / 900));
    },

    get sliderPercent() {
        const min = 1500;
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
        return Math.max(0, this.grossSystemCost - this.totalSubsidy);
    },

    get paybackYears() {
        if (this.annualSavings <= 0) return '0.0';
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

Alpine.start();
