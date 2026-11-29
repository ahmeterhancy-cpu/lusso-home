<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            multiple: @js($isMultiple()),
            url: @js(route('admin.media.search')),
            q: '',
            folder: '',
            items: [],
            page: 1,
            more: false,
            loading: false,
            error: false,
            seq: 0,
            async load(reset = true) {
                if (reset) { this.page = 1; }
                const my = ++this.seq;
                this.loading = true; this.error = false;
                try {
                    const p = new URLSearchParams({ q: this.q, sayfa: this.page, klasor: this.folder });
                    const r = await fetch(this.url + '?' + p, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!r.ok) throw new Error(r.status);
                    const d = await r.json();
                    if (my !== this.seq) return;
                    this.items = reset ? d.items : this.items.concat(d.items);
                    this.more = d.more;
                } catch (e) { this.error = true; }
                this.loading = false;
            },
            next() { this.page++; this.load(false); },
            picked(path) { return (this.state || []).includes(path); },
            toggle(path) {
                let s = Array.isArray(this.state) ? [...this.state] : [];
                if (s.includes(path)) { s = s.filter(x => x !== path); }
                else { s = this.multiple ? s.concat(path) : [path]; }
                this.state = s;
            },
        }"
        x-init="load()"
        class="lusso-mp"
    >
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
            <input type="search" x-model="q" @input.debounce.400ms="load()" placeholder="Ad veya dosya adıyla ara…"
                   style="flex:1;min-width:200px;padding:8px 10px;border:1px solid #d4d4d8;border-radius:8px;font-size:14px;background:#fff;color:#18181b">
            <select x-model="folder" @change="load()" style="padding:8px 10px;border:1px solid #d4d4d8;border-radius:8px;font-size:14px;background:#fff;color:#18181b">
                <option value="">Tüm klasörler</option>
                @foreach (\App\Filament\Resources\MediaItems\MediaItemResource::FOLDERS as $k => $label)
                    <option value="{{ $k }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <p style="font-size:13px;color:#52525b;margin:0 0 8px" x-text="(state || []).length ? (state.length + ' görsel seçildi') : 'Eklemek istediğiniz görsellere tıklayın.'"></p>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(112px,1fr));gap:8px;max-height:52vh;overflow:auto;padding:2px">
            <template x-for="i in items" :key="i.path">
                <button type="button" @click="toggle(i.path)" :title="i.name + (i.size ? ' · ' + i.size : '')"
                        :style="'position:relative;padding:0;border-radius:8px;overflow:hidden;cursor:pointer;background:#f4f4f5;aspect-ratio:1;border:3px solid ' + (picked(i.path) ? '#db8700' : 'transparent')">
                    <img :src="i.url" loading="lazy" alt="" style="width:100%;height:100%;object-fit:contain;display:block">
                    <span x-show="picked(i.path)" style="position:absolute;top:4px;right:4px;width:24px;height:24px;border-radius:50%;background:#db8700;color:#fff;font-size:14px;line-height:24px;text-align:center;font-weight:700"
                          x-text="multiple ? ((state || []).indexOf(i.path) + 1) : '✓'"></span>
                </button>
            </template>
        </div>

        <p x-show="!loading && !error && items.length === 0" style="font-size:13px;color:#71717a;padding:16px 0">Görsel bulunamadı.</p>
        <p x-show="error" style="font-size:13px;color:#dc2626;padding:8px 0">Görseller yüklenemedi, sayfayı yenileyip tekrar deneyin.</p>
        <div style="text-align:center;margin-top:10px" x-show="more || loading">
            <button type="button" @click="next()" x-show="more && !loading"
                    style="padding:6px 14px;border:1px solid #d4d4d8;border-radius:8px;font-size:13px;background:#fff;color:#18181b">Daha fazla göster</button>
            <span x-show="loading" style="font-size:13px;color:#71717a">Yükleniyor…</span>
        </div>
    </div>
</x-dynamic-component>
