(() => {
    const lab = document.querySelector('[data-drawdown-lab]');
    if (!lab) return;

    const controls = lab.querySelector('[data-drawdown-controls]');
    const capitalField = lab.querySelector('[data-field="capital"]');
    const lossField = lab.querySelector('[data-field="losses"]');
    const riskFields = [0, 1].map((index) => lab.querySelector(`[data-field="risk-${index}"]`));
    const readouts = new Map([...lab.querySelectorAll('[data-readout]')].map((item) => [item.dataset.readout, item]));
    const scenarios = [...lab.querySelectorAll('[data-scenario]')].map((item) => ({
        balance: item.querySelector('[data-result="balance"]'),
        drawdown: item.querySelector('[data-result="drawdown"]'),
        recovery: item.querySelector('[data-result="recovery"]'),
    }));
    const presets = [...lab.querySelectorAll('[data-preset]')];
    const error = lab.querySelector('#drawdown-error');
    const announcement = lab.querySelector('[data-drawdown-announcement]');
    const canvas = lab.querySelector('[data-drawdown-chart]');
    const context = canvas.getContext('2d');
    const number = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 2 });
    const toman = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 0 });
    const percent = (value) => `${number.format(value)}٪`;
    const chartColors = ['#ffb1a1', '#83e7c0'];
    let path = [];
    let chartKey = '';

    function parseCapital(value) {
        const normalized = value.trim()
            .replace(/[۰-۹٠-٩]/g, (digit) => String(digit.charCodeAt(0) % 16))
            .replace(/[٬\u00a0\u202f ]/g, ',');
        if (!/^(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)$/.test(normalized)) return NaN;
        const parsed = Number(normalized.replace(/,/g, ''));
        return parsed >= 1 && parsed <= 1e9 ? parsed : NaN;
    }

    function drawChart() {
        if (!context || !path.length) return;
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        if (!width || !height) return;

        const scale = Math.min(window.devicePixelRatio || 1, 2);
        const pixelWidth = Math.round(width * scale);
        const pixelHeight = Math.round(height * scale);
        if (canvas.width !== pixelWidth || canvas.height !== pixelHeight) {
            canvas.width = pixelWidth;
            canvas.height = pixelHeight;
        }
        context.setTransform(scale, 0, 0, scale, 0, 0);
        context.clearRect(0, 0, width, height);

        const left = 44;
        const right = width - 13;
        const top = 13;
        const bottom = height - 29;
        const last = path[0].length - 1;
        const lowest = Math.min(path[0][last], path[1][last]);
        const step = lowest < 40 ? 20 : 10;
        const minimum = Math.max(0, Math.min(90, step * Math.floor(lowest / step)));
        const horizontal = (index) => left + index / last * (right - left);
        const vertical = (value) => bottom - (value - minimum) / (100 - minimum) * (bottom - top);
        context.font = `12px ${getComputedStyle(canvas).fontFamily}`;
        context.fillStyle = '#b7cdc8';
        context.strokeStyle = '#365354';
        context.lineWidth = 1;
        context.textAlign = 'right';
        context.textBaseline = 'middle';
        for (let value = minimum; value <= 100; value += step) {
            const y = vertical(value);
            context.beginPath();
            context.moveTo(left, y);
            context.lineTo(right, y);
            context.stroke();
            context.fillText(percent(value), left - 8, y);
        }

        context.textBaseline = 'top';
        context.textAlign = 'left';
        context.fillText('شروع', left, bottom + 10);
        if (last >= 4) {
            const middle = Math.floor(last / 2);
            context.textAlign = 'center';
            context.fillText(number.format(middle), horizontal(middle), bottom + 10);
        }
        context.textAlign = 'right';
        context.fillText(`${number.format(last)} زیان`, right, bottom + 10);

        path.forEach((values, index) => {
            const trace = () => {
                context.moveTo(horizontal(0), vertical(values[0]));
                values.slice(1).forEach((value, offset) => context.lineTo(horizontal(offset + 1), vertical(value)));
            };
            if (index === 0) {
                const tint = context.createLinearGradient(0, top, 0, bottom);
                tint.addColorStop(0, '#ffb1a138');
                tint.addColorStop(1, '#ffb1a107');
                context.fillStyle = tint;
                context.beginPath();
                trace();
                context.lineTo(right, bottom);
                context.lineTo(left, bottom);
                context.closePath();
                context.fill();
            }
            context.strokeStyle = chartColors[index];
            context.lineWidth = 2.5;
            context.setLineDash(index === 0 ? [] : [6, 4]);
            context.beginPath();
            trace();
            context.stroke();
            context.setLineDash([]);
            context.fillStyle = chartColors[index];
            context.beginPath();
            context.arc(right, vertical(values[last]), index === 0 ? 5 : 3, 0, 2 * Math.PI);
            context.fill();
        });
    }

    function update(announce = false) {
        const capital = parseCapital(capitalField.value);
        const validCapital = Number.isFinite(capital);
        const losses = lossField.valueAsNumber;
        const risks = riskFields.map((field) => field.valueAsNumber);
        const key = [losses, ...risks].join(',');
        error.hidden = validCapital;
        capitalField.setAttribute('aria-invalid', String(!validCapital));
        readouts.get('losses').textContent = number.format(losses);
        presets.forEach((preset) => preset.setAttribute('aria-pressed', String(preset.dataset.preset === key)));

        const recoveries = risks.map((risk, index) => {
            const remaining = (1 - risk / 100) ** losses;
            const recovery = percent((1 / remaining - 1) * 100);
            readouts.get(`risk-${index}`).textContent = percent(risk);
            riskFields[index].setAttribute('aria-valuetext', percent(risk));
            scenarios[index].balance.textContent = validCapital ? toman.format(capital * remaining) : '—';
            scenarios[index].drawdown.textContent = percent((1 - remaining) * 100);
            scenarios[index].recovery.textContent = recovery;
            return recovery;
        });
        if (chartKey !== key) {
            chartKey = key;
            path = risks.map((risk) => Array.from({ length: losses + 1 }, (_, index) => 100 * (1 - risk / 100) ** index));
            drawChart();
        }
        if (announce) {
            announcement.textContent = `بازده لازم برای جبران افت در سناریوی الف ${recoveries[0]} و در سناریوی ب ${recoveries[1]} است.`;
        }
    }

    controls.disabled = false;
    canvas.hidden = !context;
    controls.addEventListener('input', () => update());
    controls.addEventListener('change', (event) => update(event.target !== capitalField));
    presets.forEach((preset) => preset.addEventListener('click', () => {
        const [losses, first, second] = preset.dataset.preset.split(',');
        lossField.value = losses;
        riskFields[0].value = first;
        riskFields[1].value = second;
        update(true);
    }));
    if (context) {
        new ResizeObserver(drawChart).observe(canvas);
    }
    update();
})();
