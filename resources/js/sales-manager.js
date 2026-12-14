export default function salesManager(config) {
    const stageOrder = ['met_owner', 'estimation', 'invoice', 'installation', 'follow_up'];

    return {
        // Active pipeline state
        salesStage: config.salesStage || 'met_owner',
        metWithOwner: config.metWithOwner,
        projectValue: config.projectValue !== null && config.projectValue !== '' ? String(config.projectValue) : '',
        stageNotes: {
            met_owner: config.stageNotes?.met_owner || '',
            samples: config.stageNotes?.samples || '',
            measurement: config.stageNotes?.measurement || '',
            estimate: config.stageNotes?.estimate || '',
            invoice: config.stageNotes?.invoice || '',
            installation: config.stageNotes?.installation || '',
            follow_up: config.stageNotes?.follow_up || '',
        },

        // Accordion state (start with active sales stage open)
        openStages: [config.salesStage || 'met_owner'],

        // Save status feedback
        saving: false,
        saveStatus: '',
        saveTimer: null,

        // Modals & drawers
        showQueueDrawer: false,
        showValueModal: false,
        showDueDateModal: false,
        showAttachModal: false,
        showTransferModal: false,
        showCorrectionBox: false,
        showUploadBox: false,

        // Modal form helpers
        modalValue: config.projectValue !== null && config.projectValue !== '' ? String(config.projectValue) : '',
        dueMode: config.dueStageTrigger ? 'stage' : 'date',
        attachSearch: '',
        transferBucket: 'future',
        waitMonths: 3,

        isStageOpen(key) {
            return this.openStages.includes(key);
        },

        toggleStage(key) {
            if (this.isStageOpen(key)) {
                this.openStages = this.openStages.filter((s) => s !== key);
            } else {
                this.openStages.push(key);
            }
        },

        stageState(key) {
            const currentIdx = stageOrder.indexOf(this.salesStage);
            const targetIdx = stageOrder.indexOf(key);

            if (key === 'met_owner' && this.metWithOwner === true) {
                return targetIdx === currentIdx ? 'active' : 'completed';
            }
            if (targetIdx < currentIdx) {
                return 'completed';
            }
            if (targetIdx === currentIdx) {
                return 'active';
            }
            return 'pending';
        },

        formattedValue() {
            const num = parseFloat(this.projectValue);
            if (Number.isNaN(num)) {
                return 'Set Value';
            }
            return '$' + num.toLocaleString('en-US', { maximumFractionDigits: 0 });
        },

        async setActiveStage(key) {
            this.salesStage = key;
            if (!this.isStageOpen(key)) {
                this.openStages.push(key);
            }
            await this.persistPipeline();
        },

        async setMetWithOwner(value) {
            this.metWithOwner = value;
            if (value === true && this.salesStage === 'met_owner') {
                this.salesStage = 'estimation';
                if (!this.isStageOpen('estimation')) {
                    this.openStages.push('estimation');
                }
            }
            await this.persistPipeline();
        },

        async saveModalValue() {
            this.projectValue = this.modalValue;
            this.showValueModal = false;
            await this.persistPipeline();
        },

        schedulePipelineSave() {
            clearTimeout(this.saveTimer);
            this.saveStatus = 'Unsaved...';
            this.saveTimer = setTimeout(() => this.persistPipeline(), 600);
        },

        async persistPipeline() {
            if (!config.pipelineUrl) {
                return;
            }
            this.saving = true;
            this.saveStatus = 'Saving...';
            try {
                await window.axios.patch(config.pipelineUrl, {
                    sales_stage: this.salesStage,
                    met_with_owner: this.metWithOwner,
                    project_value: this.projectValue === '' ? null : this.projectValue,
                    stage_notes: this.stageNotes,
                });
                this.saveStatus = 'Saved';
                setTimeout(() => {
                    if (this.saveStatus === 'Saved') {
                        this.saveStatus = '';
                    }
                }, 2000);
            } catch {
                this.saveStatus = 'Save failed';
            } finally {
                this.saving = false;
            }
        },
    };
}
