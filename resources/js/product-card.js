// Карточка изделия (Trello-style): просмотр и редактирование в модалке.
// Открытие — событие окна open-product-card {id}; если данные изделия уже
// есть на странице (products), view рендерится без запроса, иначе — fetch.
// Сохранение и удаление — fetch на существующие PATCH/DELETE (wantsJson).
export default function productCard(config) {
    return {
        isOpen: false,
        mode: 'view', // 'view' | 'edit'
        product: null,
        fieldDefs: config.fieldDefs ?? [],
        products: config.products ?? [],
        texts: config.texts ?? {},
        editHtml: '',
        loading: false,
        busy: false,
        error: '',
        saveError: '',

        money(kopecks) {
            return kopecks == null
                ? '—'
                : (kopecks / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₽';
        },

        qty(value) {
            return Number(value).toLocaleString('ru-RU', { maximumFractionDigits: 3 });
        },

        headers() {
            return {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.head.querySelector('meta[name=csrf-token]').content,
            };
        },

        // detail: {id} — со страницы изделий id ищется в предзагруженных данных.
        openCard(detail) {
            const id = detail?.id ?? detail?.product?.id;
            if (id == null) return;

            const local = this.products.find((p) => p.id === id);
            if (local) {
                this.show(local);
                return;
            }

            this.loading = true;
            fetch('/products/' + id, { headers: this.headers() })
                .then((res) => (res.ok ? res.json() : Promise.reject(res.status)))
                .then((data) => this.show(data.data))
                .catch(() => { this.error = this.texts.openError; })
                .finally(() => { this.loading = false; });
        },

        show(product) {
            this.product = product;
            // Определения своих полей приходят с JSON (orders/show) или заданы на странице.
            if (Array.isArray(product.field_defs) && product.field_defs.length > 0) {
                this.fieldDefs = product.field_defs;
            }
            this.error = '';
            this.saveError = '';
            this.editHtml = '';
            this.mode = 'view';
            this.isOpen = true;
        },

        close() {
            this.isOpen = false;
            this.closeEditor();
        },

        customValue(def) {
            const value = this.product?.custom_fields?.[def.key];
            if (def.type === 'bool') return value ? 'Да' : 'Нет';
            return value == null || value === '' ? '—' : String(value);
        },

        // Наценка или фиксированная цена — по режиму цены изделия.
        priceModeLabel() {
            if (this.product == null) return '';
            return this.product.price_mode === 'fixed'
                ? 'Цена задана вручную'
                : 'Наценка ' + (this.product.markup_percent ?? 0) + ' %';
        },

        // Фокус-цикл внутри модалки (по образцу components/modal.blade.php).
        focusables() {
            const selector = 'a, button, input:not([type=\'hidden\']), textarea, select, [tabindex]:not([tabindex=\'-1\'])';
            return [...this.$root.querySelectorAll(selector)].filter((el) => !el.hasAttribute('disabled'));
        },
        nextFocusable() {
            const list = this.focusables();
            return list[(list.indexOf(document.activeElement) + 1) % list.length] ?? list[0];
        },
        prevFocusable() {
            const list = this.focusables();
            const index = Math.max(0, list.indexOf(document.activeElement)) - 1;
            return list[index] ?? list[list.length - 1];
        },

        // «Изменить»: HTML-фрагмент редактора в модалку (products.edit).
        async openEditor() {
            if (this.product == null) return;
            this.loading = true;
            try {
                const res = await fetch('/products/' + this.product.id + '/edit', {
                    headers: { Accept: 'text/html', ...this.headers() },
                });
                if (! res.ok) throw new Error();
                this.editHtml = await res.text();
                this.saveError = '';
                this.mode = 'edit';
            } catch {
                this.error = this.texts.editError;
            } finally {
                this.loading = false;
            }
        },

        closeEditor() {
            this.mode = 'view';
            this.editHtml = '';
            this.saveError = '';
        },

        // Submit формы редактора перехватывается: обычный POST уводил бы со
        // страницы, карточка сохраняет fetch'ем и остаётся открытой.
        async save(event) {
            const form = event.target;
            form.querySelectorAll('[data-error-for]').forEach((el) => { el.innerHTML = ''; });
            this.saveError = '';
            this.busy = true;
            try {
                // В FormData лежит _method=PATCH (форма редактора) — Laravel сделает update.
                const res = await fetch(form.action, { method: 'POST', headers: this.headers(), body: new FormData(form) });
                if (res.status === 422) {
                    const data = await res.json();
                    this.injectErrors(form, data.errors ?? {});
                    return;
                }
                if (! res.ok) throw new Error();

                const data = await res.json();
                this.product = data.data;
                // Кэш страницы обновляем тоже: иначе повторное открытие той же
                // строки показало бы старые данные, хотя список уже обновился.
                const cached = this.products.find((p) => p.id === this.product.id);
                if (cached) Object.assign(cached, this.product);
                this.closeEditor();
                // Список изделий обновляет строку (имя/цена) без перезагрузки.
                window.dispatchEvent(new CustomEvent('product-updated', { detail: this.product }));
            } catch {
                this.saveError = this.texts.saveError;
            } finally {
                this.busy = false;
            }
        },

        // Точный ключ валидации (materials.0.material_id) — в свой слот,
        // иначе — в слот базового поля (materials).
        injectErrors(form, errors) {
            for (const [key, messages] of Object.entries(errors)) {
                const slot = form.querySelector('[data-error-for="' + key + '"]')
                    ?? form.querySelector('[data-error-for="' + key.split('.')[0] + '"]');
                if (! slot) continue;
                slot.replaceChildren(...messages.map((m) => {
                    const p = document.createElement('p');
                    p.className = 'text-sm text-status-danger';
                    p.textContent = m;
                    return p;
                }));
            }
        },

        // Удаление: вызывается и кнопкой в карточке, и кнопкой в строке списка
        // (строка шлёт событие destroy-product).
        async destroy(id) {
            id = id ?? this.product?.id;
            if (id == null) return;
            const name = this.product?.id === id ? (this.product?.name ?? '') : (this.products.find((p) => p.id === id)?.name ?? '');
            if (! window.confirm((this.texts.confirmDelete ?? 'Удалить :name?').replace(':name', name))) return;

            this.busy = true;
            try {
                const res = await fetch('/products/' + id, { method: 'DELETE', headers: this.headers() });
                if (! res.ok) throw new Error();
                window.dispatchEvent(new CustomEvent('product-destroyed', { detail: { id } }));
                this.close();
            } catch {
                this.error = this.texts.deleteError;
            } finally {
                this.busy = false;
            }
        },
    };
}
