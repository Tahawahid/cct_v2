export default function entryWizard(config) {
    let noteUidCounter = 1;

    const makeNote = (body = '') => ({
        uid: `note-${noteUidCounter++}`,
        body: body || '',
    });

    const initialNotes = Array.isArray(config.initial.notes) && config.initial.notes.length > 0
        ? config.initial.notes.map((n) => makeNote(typeof n === 'string' ? n : (n?.body || '')))
        : [makeNote('')];

    return {
        step: 1,
        totalSteps: 4,
        steps: [
            { id: 1, title: 'Client & Site', short: 'Site' },
            { id: 2, title: 'People', short: 'People' },
            { id: 3, title: 'Construction & CPE', short: 'CPE' },
            { id: 4, title: 'Notes & Routing', short: 'Route' },
        ],

        // Step 1
        name: config.initial.name || '',
        siteAddress: config.initial.site_address || '',
        buildingType: config.initial.building_type || '',
        numberOfUnits: config.initial.number_of_units || 1,
        addressMatch: null,
        checkingAddress: false,
        addressTimer: null,

        // Step 2: Repeatable people (starts with 1 person by default)
        contacts: Array.isArray(config.initial.contacts) && config.initial.contacts.length > 0
            ? config.initial.contacts.map((c, idx) => ({
                role: c.role || 'builder',
                role_label: c.role_label || '',
                name: c.name || '',
                company: c.company || '',
                phone: c.phone || '',
                email: c.email || '',
                is_primary: Boolean(c.is_primary ?? idx === 0),
            }))
            : [{ role: 'builder', role_label: '', name: '', company: '', phone: '', email: '', is_primary: true }],

        // Step 3: Construction & CPE
        currentStage: config.initial.current_stage || '',
        currentStageCompletion: config.initial.current_stage_completion !== null && config.initial.current_stage_completion !== ''
            ? Number(config.initial.current_stage_completion)
            : '',
        cpeFactors: {
            work_activity_level: config.initial.work_activity_level || '',
            materials_status: config.initial.materials_status || '',
            builder_type: config.initial.builder_type || '',
            visible_bottlenecks: Array.isArray(config.initial.visible_bottlenecks) ? config.initial.visible_bottlenecks : [],
            stories: config.initial.stories || '',
            square_footage: config.initial.square_footage || '',
            lot_type: config.initial.lot_type || '',
            neighborhood_type: config.initial.neighborhood_type || '',
            architectural_complexity: config.initial.architectural_complexity || '',
        },
        showAllFactors: Boolean(config.initial.has_any_factor),
        checkpoints: config.checkpoints || {},
        cpePreview: null,
        loadingPreview: false,
        previewTimer: null,

        // Step 4: Multiple Rich-Text Notes, Photos & Destination
        notes: initialNotes,
        bucket: config.initial.bucket || 'entries',
        waitMonths: config.initial.wait_months || 3,
        dueDate: config.initial.due_date || '',
        dueStageTrigger: config.initial.due_stage_trigger || '',
        selectedPhotos: [],

        init() {
            if (this.currentStage) {
                this.fetchCpePreview();
            }
        },

        goToStep(target) {
            if (target >= 1 && target <= this.totalSteps) {
                this.step = target;
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },

        nextStep() {
            this.goToStep(this.step + 1);
        },

        prevStep() {
            this.goToStep(this.step - 1);
        },

        // ---- Contacts ----
        addPerson() {
            this.contacts.push({
                role: 'developer',
                role_label: '',
                name: '',
                company: '',
                phone: '',
                email: '',
                is_primary: this.contacts.length === 0,
            });
        },

        removePerson(index) {
            if (this.contacts.length <= 1) {
                this.contacts[0] = { role: 'builder', role_label: '', name: '', company: '', phone: '', email: '', is_primary: true };
                return;
            }
            const wasPrimary = this.contacts[index].is_primary;
            this.contacts.splice(index, 1);
            if (wasPrimary && this.contacts.length > 0) {
                this.contacts[0].is_primary = true;
            }
        },

        setPrimary(index) {
            this.contacts.forEach((c, i) => {
                c.is_primary = i === index;
            });
        },

        // ---- Multiple Rich-Text Notes ----
        addNote() {
            const newNote = makeNote('');
            this.notes.push(newNote);
            this.$nextTick(() => {
                const el = document.querySelector(`[data-note-editor="${newNote.uid}"]`);
                if (el) {
                    el.focus();
                }
            });
        },

        removeNote(index) {
            if (this.notes.length <= 1) {
                const uid = this.notes[0].uid;
                this.notes[0].body = '';
                const el = document.querySelector(`[data-note-editor="${uid}"]`);
                if (el) {
                    el.innerHTML = '';
                }
                return;
            }
            this.notes.splice(index, 1);
        },

        formatNote(uid, command) {
            const el = document.querySelector(`[data-note-editor="${uid}"]`);
            if (!el) {
                return;
            }
            el.focus();
            document.execCommand(command, false, null);
            const idx = this.notes.findIndex((n) => n.uid === uid);
            if (idx !== -1) {
                this.notes[idx].body = el.innerHTML;
            }
        },

        syncNote(index, el) {
            if (this.notes[index]) {
                this.notes[index].body = el.innerHTML;
            }
        },

        pastePlainText(event, index) {
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
            this.syncNote(index, event.currentTarget);
        },

        // ---- CPE & Address ----
        checkpointDescription(value) {
            if (!this.currentStage || !this.checkpoints[this.currentStage]) {
                return `${value}% complete`;
            }
            return this.checkpoints[this.currentStage][value] || `${value}% complete`;
        },

        onAddressInput() {
            clearTimeout(this.addressTimer);
            const trimmed = (this.siteAddress || '').trim();
            if (trimmed.length < 5) {
                this.addressMatch = null;
                return;
            }

            this.addressTimer = setTimeout(async () => {
                this.checkingAddress = true;
                try {
                    const res = await window.axios.get(config.urls.checkAddress, {
                        params: {
                            address: trimmed,
                            ignore_id: config.clientId || 0,
                        },
                    });
                    this.addressMatch = res.data.match || null;
                } catch {
                    this.addressMatch = null;
                } finally {
                    this.checkingAddress = false;
                }
            }, 350);
        },

        scheduleCpePreview() {
            clearTimeout(this.previewTimer);
            if (!this.currentStage) {
                this.cpePreview = null;
                return;
            }
            this.previewTimer = setTimeout(() => this.fetchCpePreview(), 150);
        },

        async fetchCpePreview() {
            if (!this.currentStage) {
                this.cpePreview = null;
                return;
            }

            this.loadingPreview = true;
            try {
                const res = await window.axios.post(config.urls.cpePreview, {
                    current_stage: this.currentStage,
                    current_stage_completion: this.currentStageCompletion === '' ? 0 : this.currentStageCompletion,
                    number_of_units: this.numberOfUnits || 1,
                    ...this.cpeFactors,
                });
                this.cpePreview = res.data.ready ? res.data : null;
            } catch {
                this.cpePreview = null;
            } finally {
                this.loadingPreview = false;
            }
        },

        handlePhotoSelect(event) {
            const files = Array.from(event.target.files || []);
            this.selectedPhotos = files.map((file) => ({
                name: file.name,
                size: `${Math.max(1, Math.round(file.size / 1024))} KB`,
                isImage: file.type.startsWith('image/'),
                previewUrl: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
            }));
        },

        isCpeSyncedBucket(key) {
            return (config.cpeSyncBuckets || []).includes(key);
        },
    };
}
