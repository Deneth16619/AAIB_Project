import {
    createIcons, AppWindow, Bell, CalendarClock, ChevronDown, ChevronUp, CircleCheck, CircleHelp, Clock, Download, FileText, Flame, Headset,
    History, Lock, MessageSquare, Minus, Monitor, Network, Package, Paperclip, Pencil, Play, Plus, Printer, RotateCcw, Search, Send,
    TriangleAlert, UserCheck, Wrench, Zap,
} from 'lucide';

const icons = {
    AppWindow, Bell, CalendarClock, ChevronDown, ChevronUp, CircleCheck, CircleHelp, Clock, Download, FileText, Flame, Headset,
    History, Lock, MessageSquare, Minus, Monitor, Network, Package, Paperclip, Pencil, Play, Plus, Printer, RotateCcw, Search, Send,
    TriangleAlert, UserCheck, Wrench, Zap,
};
createIcons({ icons, attrs: { 'aria-hidden': 'true' } });

// Asks before a step that cannot be undone, and stops a form from being sent twice.
document.querySelectorAll('.desk form[method="POST"]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sent || (form.dataset.confirm && !window.confirm(form.dataset.confirm))) {
            event.preventDefault();
            return;
        }
        form.dataset.sent = '1';
    });
});
// Coming back with the browser's Back button must not leave forms blocked.
window.addEventListener('pageshow', () => document.querySelectorAll('.desk form[data-sent]').forEach((form) => delete form.dataset.sent));

document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));

// Shows cost fields only for a cost entry.
document.querySelectorAll('[data-entry-type]').forEach((select) => {
    const box = select.form.querySelector('[data-cost]');
    const update = () => {
        box.hidden = select.value !== 'cost';
        box.querySelectorAll('input, select').forEach((field) => { field.disabled = box.hidden; });
    };
    select.addEventListener('change', update);
    update();
});

// Search box that fills a hidden id field.
document.querySelectorAll('[data-picker]').forEach((picker) => {
    const [text, id] = [picker.querySelector('[data-picker-text]'), picker.querySelector('[type="hidden"]')];
    const list = document.createElement('ul');
    list.hidden = true;
    picker.append(list);
    let timer;
    let latest = 0;

    const choose = (row) => {
        id.value = row.id;
        text.value = row.label;
        text.setCustomValidity('');
        list.hidden = true;
        text.focus();
    };
    const show = (rows) => {
        list.replaceChildren(...rows.map((row) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = row.hint ? `${row.label} (${row.hint})` : row.label;
            button.addEventListener('click', () => choose(row));
            const item = document.createElement('li');
            item.append(button);
            return item;
        }));
        if (rows.length === 0) {
            const item = document.createElement('li');
            item.className = 'none';
            item.textContent = 'Nothing found';
            list.append(item);
        }
        list.hidden = false;
    };

    text.addEventListener('input', () => {
        id.value = '';
        text.setCustomValidity(text.value.trim() ? 'Choose an entry from the list.' : '');
        clearTimeout(timer);
        const term = text.value.trim();
        const request = ++latest;
        if (term.length < 2) {
            list.hidden = true;
            return;
        }
        timer = setTimeout(async () => {
            const response = await fetch(`${picker.dataset.picker}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' } }).catch(() => null);
            if (request === latest) {
                show(response?.ok ? await response.json() : []);
            }
        }, 250);
    });
    picker.addEventListener('keydown', (event) => { if (event.key === 'Escape') list.hidden = true; });
    picker.addEventListener('focusout', (event) => { if (!picker.contains(event.relatedTarget)) list.hidden = true; });
});

// Charts. Colours checked for contrast and colour blindness against white.
const canvases = document.querySelectorAll('canvas[data-chart]');
if (canvases.length) {
    const { default: Chart } = await import('chart.js/auto');
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = '#526173';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.animation = false;
    const colours = ['#2a5caa', '#0d9488'];
    const count = { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e6ebf1' }, border: { display: false } };
    const names = { grid: { display: false } };

    canvases.forEach((canvas) => {
        const { type, labels, series } = JSON.parse(canvas.dataset.chart);
        const line = type === 'line';
        new Chart(canvas, {
            type,
            data: {
                labels,
                datasets: series.map((s, i) => ({
                    label: s.name, data: s.data, borderColor: colours[i], backgroundColor: colours[i],
                    ...(line ? { borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0 } : { maxBarThickness: 18, borderRadius: 4 }),
                })),
            },
            options: {
                indexAxis: line ? 'x' : 'y',
                interaction: line ? { mode: 'index', intersect: false } : { mode: 'nearest', axis: 'y', intersect: false },
                scales: line ? { x: { ...names, ticks: { maxTicksLimit: 7, maxRotation: 0 } }, y: count } : { x: count, y: names },
                plugins: { legend: { display: series.length > 1, position: 'top', align: 'end', labels: { boxWidth: 12, boxHeight: 12 } } },
            },
        });
    });
}
