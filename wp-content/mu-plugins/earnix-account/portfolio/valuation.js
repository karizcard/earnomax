(() => {
    'use strict';

    const form = document.querySelector('#portfolio-form');
    if (!form) return;

    const separator = '٬';
    const separators = /[,٬]/g;
    const decimalInput = /^([0-9۰-۹٠-٩,٬]*)([.٫][0-9۰-۹٠-٩]*)?$/u;
    const thousands = /([0-9۰-۹٠-٩])(?=(?:[0-9۰-۹٠-٩]{3})+$)/gu;
    const pastedGroups = /^[0-9۰-۹٠-٩]{1,3}(?:[,٬][0-9۰-۹٠-٩]{3})+$/u;

    function formatNumber(value, pasted = false) {
        const parts = value.match(decimalInput);
        if (!parts) return value;
        const [, integer, fraction = ''] = parts;
        if (pasted && /[,٬]/.test(integer) && !pastedGroups.test(integer)) return value;
        return integer.replace(separators, '').replace(thousands, '$1' + separator) + fraction;
    }

    function formatField(field, event) {
        if (event?.isComposing) return;
        const original = field.value;
        const formatted = formatNumber(original, ['insertFromPaste', 'insertFromDrop'].includes(event?.inputType));
        if (formatted === original) return;

        const significantBeforeCaret = original.slice(0, field.selectionStart).replace(separators, '').length;
        let caret = 0;
        for (let remaining = significantBeforeCaret; remaining > 0 && caret < formatted.length; caret++) {
            if (formatted[caret] !== separator) remaining--;
        }
        if (event?.inputType === 'deleteContentForward' && formatted[caret] === separator) caret++;
        field.value = formatted;
        field.setSelectionRange(caret, caret);
    }

    form.querySelectorAll('input[data-portfolio-number]').forEach(field => {
        formatField(field);
        field.addEventListener('input', event => { formatField(field, event); });
    });

    if (!form.hasAttribute('data-valuation-url')) return;

    const fields = form.elements;
    const status = form.querySelector('[data-valuation-status]');
    const submit = form.querySelector('[type="submit"]');
    const contract = fields.namedItem('contract_size');
    const contractLabel = form.querySelector('[data-valuation-contract]');
    const defaultCurrency = form.dataset.currency;
    const pricingInputs = new Set(['name', 'quantity', 'unit', 'contract_size']);
    let timer;
    let pending;
    let latest = 0;

    function setAutomatic(active) {
        fields.value.readOnly = active;
        fields.currency.disabled = active;
    }

    function toggleContract() {
        if (!contract) return;
        const usingLots = fields.unit.value === 'lot';
        contractLabel.hidden = !usingLots;
        contract.disabled = !usingLots;
        form.toggleAttribute('data-lot', usingLots);
    }

    async function calculate(values, revision) {
        const controller = new AbortController();
        pending = controller;
        try {
            const options = {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.dataset.valuationNonce },
                body: JSON.stringify(values),
                signal: controller.signal,
            };
            let response = await fetch(form.dataset.valuationUrl, options);
            if (response.status === 503 && revision === latest) {
                // The shared price feed may have just queued an asynchronous refresh.
                await new Promise(resolve => setTimeout(resolve, 1200));
                if (revision !== latest) return;
                response = await fetch(form.dataset.valuationUrl, options);
            }
            const quote = await response.json();
            if (revision !== latest) return;
            if (!response.ok) throw new Error(quote.message || 'قیمت مرجع در دسترس نیست.');
            fields.value.value = formatNumber(quote.value);
            fields.currency.value = quote.currency;
            fields.pricing_mode.value = 'auto';
            setAutomatic(true);
            status.textContent = quote.note;
        } catch (error) {
            if (revision !== latest || error.name === 'AbortError') return;
            const message = error instanceof SyntaxError || error instanceof TypeError ? 'قیمت مرجع در دسترس نیست.' : error.message;
            status.textContent = message + ' می‌توانید ارزش را دستی وارد کنید.';
        } finally {
            if (revision === latest) {
                pending = null;
                submit.disabled = false;
            }
        }
    }

    function schedule() {
        const revision = ++latest;
        clearTimeout(timer);
        pending?.abort();
        pending = null;
        toggleContract();

        if (fields.pricing_mode.value !== 'manual') {
            fields.value.value = '';
            fields.currency.value = defaultCurrency;
        }
        fields.pricing_mode.value = 'manual';
        setAutomatic(false);
        submit.disabled = false;
        status.textContent = '';

        const values = {
            market: fields.market.value,
            name: fields.name.value.trim(),
            quantity: fields.quantity.value.trim(),
            unit: fields.unit.value,
            contract_size: contract && !contract.disabled ? contract.value.trim() : '',
        };
        if (!values.name || !values.quantity) return;
        if (values.unit === 'lot' && !values.contract_size) {
            status.textContent = 'برای محاسبه، تعداد واحد در هر لات را وارد کنید.';
            return;
        }
        submit.disabled = true;
        status.textContent = 'در حال دریافت قیمت مرجع…';
        timer = setTimeout(() => { void calculate(values, revision); }, 320);
    }

    toggleContract();
    setAutomatic(fields.pricing_mode.value === 'keep');
    form.addEventListener('input', event => {
        if (pricingInputs.has(event.target.name)) schedule();
    });
})();
