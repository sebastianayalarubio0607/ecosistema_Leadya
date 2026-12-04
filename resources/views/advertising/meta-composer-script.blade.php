<script>
(() => {
    const metaFieldAliases = {
        campaign: {
            daily_budget: 'amount', lifetime_budget: 'amount', special_ad_categories: 'categories',
            special_ad_category_country: 'countries', is_adset_budget_sharing_enabled: 'share_budget', start_time: 'start',
            stop_time: 'end', adlabels: 'label_ids', product_catalog_id: 'catalog_id', application_id: 'app_id', object_store_url: 'store_url',
        },
        group: {
            destination_type: 'destination', optimization_goal: 'goal', pixel_id: 'pixel', custom_event_type: 'event', page_id: 'page',
            whats_app_business_phone_number_id: 'phone', application_id: 'app_id', object_store_url: 'store_url',
            daily_budget: 'budget', lifetime_budget: 'budget', bid_amount: 'bid_cap', bid_strategy: 'bid_cap', start_time: 'start', end_time: 'end',
            geo_locations: 'countries', custom_locations: 'locations', genders: 'gender', publisher_platforms: 'placements', device_platforms: 'devices',
            custom_audiences: 'audiences', excluded_custom_audiences: 'excluded_audiences', targeting_automation: 'audience_mode',
        },
        ad: {
            page_id: 'page', instagram_user_id: 'instagram', image_hash: 'image', child_attachments: 'images', video_id: 'video',
            link: 'url', caption: 'display_url', lead_gen_form_id: 'form_id', message: 'text', link_description: 'description',
            call_to_action: 'cta', 'link_data.name': 'title',
        },
    };

    window.metaAdvertisingComposer = (config) => ({
        ...config,
        groups: [],
        ads: [],
        files: {},
        previewUrls: {},
        campaign: {},
        parentId: config.parentId,
        active: 'campaign',
        sequence: 0,
        error: '',
        issues: {},
        correctionFocus: null,
        clearMarks: [],
        reviewError: '',
        reviewId: null,
        summary: [],
        loading: false,
        sending: false,
        includeChildren: true,
        suffix: '(copia)',

        init() {
            if (this.source) {
                this.suffix = this.draft?.suffix ?? this.suffix;
                if (this.draft?.children !== undefined) this.includeChildren = [true, 1, '1'].includes(this.draft.children);
            } else {
                this.restoreDraft();
                if (this.resource === 'campaign' && !this.groups.length) {
                    this.addGroup();
                    this.active = 'campaign';
                }
                if (this.resource === 'group' && !this.groups.length) this.addGroup();
                if (this.resource === 'ad' && !this.ads.length) this.addAd();
                if (this.resource === 'campaign') this.$nextTick(() => this.readCampaign());
            }
            this.showIssues({}, this.previousError ?? {}, this.previousError?.user_message ?? this.previousMessage);
            if (this.reviewOnOpen) this.$nextTick(() => this.review());
        },
        restoreDraft() {
            this.campaign = this.draft?.campaign ?? {};
            const restoreAd = (data, path, group = null) => {
                const ad = this.addAd(group, data);
                if (!ad) return;
                const upload = this.uploads?.[path];
                if (upload) {
                    const bytes = Uint8Array.from(atob(upload.bytes), (character) => character.charCodeAt(0));
                    const type = upload.bytes.startsWith('iVBOR') ? 'image/png' : 'image/jpeg';
                    this.setFile(ad.key, new File([bytes], upload.name, {type}));
                }
            };
            this.draft?.groups?.forEach((data, index) => {
                const group = this.addGroup(data, false);
                if (!group) return;
                const path = 'groups.' + index;
                data.ads?.forEach((ad, adIndex) => restoreAd(ad, path + '.ads.' + adIndex, group));
            });
            this.draft?.ads?.forEach((ad, index) => restoreAd(ad, 'ads.' + index));
            this.active = this.resource === 'campaign' ? 'campaign' : this.groups[0]?.key || this.ads[0]?.key;
        },
        stepKeys() {
            const keys = { campaign: 'campaign' };
            this.groups.forEach((group, index) => {
                const path = 'groups.' + index;
                keys[path] = group.key;
                group.ads.forEach((ad, adIndex) => { keys[path + '.ads.' + adIndex] = ad.key; });
            });
            this.ads.forEach((ad, index) => { keys['ads.' + index] = ad.key; });
            return keys;
        },
        issueTarget(path, fallback, keys) {
            const match = /^(campaign|groups\.\d+(?:\.ads\.\d+)?|ads\.\d+)(?:\.|$)/.exec(path);
            const step = match?.[1] || fallback;
            const key = keys[step] || 'context';
            const field = match ? path.slice(match[0].length) : path;
            const parts = field.split('.').filter((part) => /^[a-z][a-z_0-9]*$/.test(part));
            const type = key === 'campaign' ? 'campaign' : key.split('-')[0];
            const aliases = metaFieldAliases[type] ?? {};
            const mapped = aliases[parts.join('.')] || [...parts].reverse().map((part) => aliases[part]).find(Boolean);
            return { key, field: mapped || parts[0] || '_step' };
        },
        showIssues(errors, diagnostic, message, keys = this.stepKeys()) {
            const issues = Object.create(null);
            const add = ({key, field}, description) => {
                (issues[key] ??= Object.create(null))[field] ??= description;
            };
            Object.entries(errors).forEach(([path, descriptions]) => {
                if (path !== 'meta') add(this.issueTarget(path, diagnostic.step, keys), descriptions[0] || message);
            });
            (diagnostic.fields ?? []).forEach((field) => add(this.issueTarget(field, diagnostic.step, keys), message));
            if (diagnostic.step && !Object.keys(issues).length) {
                add(this.issueTarget(diagnostic.step, null, keys), message);
            }
            const firstKey = Object.keys(issues)[0];
            if (firstKey && firstKey !== 'context') this.active = firstKey;
            this.correctionFocus = firstKey || null;
            this.issues = issues;
        },
        scheduleCorrections(root, active, issues) {
            this.$nextTick(() => this.paintCorrections(root, active, issues));
        },
        paintCorrections(root, active, issues) {
            [...this.clearMarks].reverse().forEach((clear) => clear());
            this.clearMarks = [];
            let focus = null;
            for (const scope of root.querySelectorAll('[data-editor-step]')) {
                const key = scope.dataset.editorStep;
                if (key !== active && key !== 'context') continue;
                const fields = issues[key] || {};
                const wrappers = [scope, ...scope.querySelectorAll('[data-meta-field]')];
                const controls = [...scope.querySelectorAll('input[x-model], select[x-model], textarea[x-model]')];
                for (const [field, message] of Object.entries(fields)) {
                    const explicit = wrappers.find((element) => element.dataset.metaField?.split(' ').includes(field));
                    const control = controls.find((element) => element.getAttribute('x-model').split('.').at(-1) === field);
                    const target = explicit ?? control?.closest('label');
                    if (!target || !target.getClientRects().length) continue;
                    const input = control ?? target.querySelector('input, select, textarea');
                    const feedback = document.createElement('span');
                    feedback.dataset.metaFeedback = '';
                    feedback.id = 'meta-error-' + key + '-' + field;
                    feedback.textContent = 'Revisar · ' + message;
                    target.dataset.metaHighlight = '';
                    target.append(feedback);
                    const description = input?.getAttribute('aria-describedby');
                    const invalid = input?.getAttribute('aria-invalid');
                    input?.setAttribute('aria-invalid', 'true');
                    input?.setAttribute('aria-describedby', [description, feedback.id].filter(Boolean).join(' '));
                    if (this.correctionFocus === key) focus ??= input?.disabled ? target : (input ?? target);
                    this.clearMarks.push(() => {
                        delete target.dataset.metaHighlight;
                        feedback.remove();
                        if (!input) return;
                        description ? input.setAttribute('aria-describedby', description) : input.removeAttribute('aria-describedby');
                        invalid ? input.setAttribute('aria-invalid', invalid) : input.removeAttribute('aria-invalid');
                    });
                }
            }
            if (this.correctionFocus) {
                this.correctionFocus = null;
                focus ??= this.$refs.error?.getClientRects().length ? this.$refs.error : null;
                focus?.focus({preventScroll:true});
                focus?.scrollIntoView({block:'center'});
            }
        },
        get parent() {
            return this.parents.find((parent) => parent.id === this.parentId);
        },
        get totalAds() {
            return this.ads.length + this.groups.reduce((count, group) => count + group.ads.length, 0);
        },
        summaryCount(resource) {
            return this.summary.filter((step) => step.resource === resource).length;
        },
        get usesCampaignBudget() {
            return this.resource === 'campaign'
                ? ['daily', 'total'].includes(this.campaign.budget_level)
                : this.parent?.budget;
        },
        get objective() {
            return this.resource === 'campaign' ? this.campaign.objective : this.parent?.objective;
        },
        readCampaign() {
            if (!this.$refs.campaignForm) return;
            const values = {};
            for (const [name, value] of new FormData(this.$refs.campaignForm)) {
                const match = /^campaign\[([^\]]+)\](\[\])?$/.exec(name);
                if (!match || !value.trim()) continue;
                if (match[2]) (values[match[1]] ??= []).push(value);
                else values[match[1]] = value.trim();
            }
            this.campaign = values;
        },
        addGroup(values = {}, withAd = true) {
            if (this.groups.length >= this.maxGroups) return;
            const key = 'group-' + ++this.sequence;
            const group = this.restoreValues({
                key, name: '', destination: this.objective === 'OUTCOME_APP_PROMOTION' ? 'APP' : 'WEBSITE', goal: '', pixel: '', event: '', page: '', phone: '', app_id: '', store_url: '',
                budget_type: 'daily', budget: '', bid_cap: '', start: '', end: '', countries: [], locations: [], age_min: '', age_max: '',
                gender: 'all', placements: [], placement_mode: 'automatic', devices: [], audience_mode: 'automatic',
                audiences: [], excluded_audiences: [],
            }, values);
            this.groups.push({ ...group, key, ads: [] });
            const added = this.groups.at(-1);
            if (withAd && this.resource === 'campaign') this.addAd(added);
            this.active = key;
            return added;
        },
        addAd(group = null, values = {}) {
            if (this.totalAds >= this.maxAds) return;
            const key = 'ad-' + ++this.sequence;
            const list = group?.ads ?? this.ads;
            const ad = this.restoreValues({
                key, name: '', page: group?.page || this.parent?.page || this.campaign.page_id || '', instagram: '', format: 'image',
                image: '', images: [], video: '', creative_id: '', url: '', display_url: '', form_id: '',
                text: '', title: '', description: '', cta: 'LEARN_MORE', url_tags: '', conversion_domain: '',
            }, values);
            list.push({ ...ad, key });
            this.active = key;
            return list.at(-1);
        },
        restoreValues(defaults, values) {
            return Object.fromEntries(Object.entries(defaults).map(([key, value]) => [key, values[key] ?? value]));
        },
        select(key) {
            this.active = key;
        },
        duplicateAd(source) {
            const ad = JSON.parse(JSON.stringify(source));
            ad.key = 'ad-' + ++this.sequence;
            ad.name = (source.name || 'Anuncio').slice(0, 111) + ' (copia)';
            if (this.files[source.key]) this.setFile(ad.key, this.files[source.key]);
            return ad;
        },
        duplicateGroup(group) {
            if (this.groups.length >= this.maxGroups || this.totalAds + group.ads.length > this.maxAds) return;
            const copy = JSON.parse(JSON.stringify(group));
            copy.key = 'group-' + ++this.sequence;
            copy.name = (group.name || 'Conjunto').slice(0, 111) + ' (copia)';
            copy.ads = group.ads.map((ad) => this.duplicateAd(ad));
            this.groups.push(copy);
            this.active = copy.key;
        },
        appendAdCopy(list, source) {
            if (this.totalAds >= this.maxAds) return;
            const copy = this.duplicateAd(source);
            list.push(copy);
            this.active = copy.key;
        },
        removeGroup(group) {
            group.ads.forEach((ad) => this.setFile(ad.key, null));
            this.groups = this.groups.filter((item) => item.key !== group.key);
            this.active = this.resource === 'campaign' ? 'campaign' : this.groups[0]?.key;
        },
        removeAd(list, ad, group) {
            this.setFile(ad.key, null);
            list.splice(list.indexOf(ad), 1);
            this.active = group?.key ?? this.ads[0]?.key;
        },
        setFile(key, file) {
            if (this.previewUrls[key]) URL.revokeObjectURL(this.previewUrls[key]);
            if (file) {
                this.files[key] = file;
                this.previewUrls[key] = URL.createObjectURL(file);
            } else {
                delete this.files[key];
                delete this.previewUrls[key];
            }
        },
        imageUrl(ad) {
            if (ad.format === 'image' && this.previewUrls[ad.key]) return this.previewUrls[ad.key];
            const selected = ad.format === 'carousel' ? ad.images[0] : ad.image;
            return this.lookup.images?.find((entry) => entry.id === selected)?.url ?? '';
        },
        groupDestinations() {
            return Object.entries(this.destinations).filter(([key]) => this.groupGoals(key).length > 0);
        },
        groupGoals(destination) {
            const allowed = this.objectiveGoals[this.objective];
            return (this.destinationGoals[destination] ?? []).filter((goal) => !allowed || allowed.includes(goal));
        },
        adDestination(group) {
            return group?.destination ?? this.parent?.destination;
        },
        inheritedPage(group) {
            return group?.page || this.parent?.page || '';
        },
        clean(record) {
            return Object.fromEntries(Object.entries(record)
                .filter(([key, value]) => key !== 'key' && !(typeof value === 'string' && !value.trim()))
                .map(([key, value]) => [key, typeof value === 'string' ? value.trim() : value]));
        },
        adData(ad, group, path, form) {
            const data = this.clean(ad);
            data.page = this.inheritedPage(group) || ad.page;
            const destination = this.adDestination(group);
            if (destination !== 'WEBSITE') ['url', 'url_tags', 'display_url', 'conversion_domain'].forEach((field) => delete data[field]);
            if (destination !== 'ON_AD') delete data.form_id;
            if (ad.format !== 'existing') delete data.creative_id;
            if (ad.format !== 'carousel') delete data.images;
            if (ad.format !== 'video') delete data.video;
            if (!['image', 'video'].includes(ad.format)) delete data.image;
            if (ad.format === 'image' && this.files[ad.key]) form.append(path, this.files[ad.key]);
            return data;
        },
        payload() {
            const form = new FormData();
            let draft;
            if (this.source) {
                draft = { copy_id: this.source.id, children: this.resource !== 'ad' && this.includeChildren, suffix: this.suffix };
            } else {
                draft = {};
                if (this.resource === 'campaign') {
                    this.readCampaign();
                    draft.campaign = this.campaign;
                    draft.currency_signature = this.signature;
                } else {
                    draft.parent = this.parentId;
                }
                if (this.resource !== 'ad') {
                    draft.groups = this.groups.map((group, index) => {
                        const data = this.clean(group);
                        if (group.placement_mode !== 'manual') {
                            delete data.placements;
                            delete data.devices;
                        }
                        if (group.destination !== 'WHATSAPP') delete data.phone;
                        if (group.destination !== 'APP') ['app_id', 'store_url'].forEach((field) => delete data[field]);
                        if (group.destination !== 'WEBSITE' && !(group.destination === 'APP' && group.goal === 'OFFSITE_CONVERSIONS')) delete data.event;
                        if (group.destination !== 'WEBSITE' && group.goal !== 'QUALITY_LEAD') delete data.pixel;
                        data.ads = group.ads.map((ad, adIndex) => this.adData(ad, group, `files[groups][${index}][ads][${adIndex}]`, form));
                        return data;
                    });
                } else {
                    draft.ads = this.ads.map((ad, index) => this.adData(ad, null, 'files[ads][' + index + ']', form));
                }
            }
            form.append('draft', JSON.stringify(draft));
            return form;
        },
        async request(url, body) {
            const response = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
                body,
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstField = Object.keys(data.errors || {})[0];
                const error = new Error(data.errors?.[firstField]?.[0] || data.message || 'No se pudo completar la solicitud.');
                error.fields = data.errors ?? {};
                error.diagnostic = data.diagnostic;
                throw error;
            }
            return data;
        },
        async review() {
            if (this.loading) return;
            this.error = '';
            this.reviewError = '';
            this.loading = true;
            const keys = this.stepKeys();
            try {
                const data = await this.request(this.reviewUrl, this.payload());
                this.reviewId = data.id;
                this.summary = data.summary;
                this.issues = {};
                this.$refs.dialog.showModal();
            } catch (error) {
                const code = [error.diagnostic?.code, error.diagnostic?.subcode].filter(Boolean).join(' / ');
                const reference = error.diagnostic?.reference;
                this.error = [error.message, code ? 'Código de Meta ' + code : null, reference ? 'Referencia ' + reference : null].filter(Boolean).join(' · ');
                this.showIssues(error.fields ?? {}, error.diagnostic ?? {}, error.message, keys);
                if (!this.correctionFocus) this.$nextTick(() => this.$refs.error?.focus());
            } finally {
                this.loading = false;
            }
        },
        async confirm() {
            if (this.sending || !this.reviewId) return;
            this.reviewError = '';
            this.sending = true;
            const form = new FormData();
            form.append('review_id', this.reviewId);
            if (this.parentId) form.append('parent_id', this.parentId);
            try {
                const result = await this.request(this.confirmUrl, form);
                window.location.assign(result.url);
            } catch (error) {
                this.reviewError = error.message;
                this.sending = false;
            }
        },
    });
})();
</script>
