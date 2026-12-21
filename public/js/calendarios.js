(() => {
    if (!window.flatpickr) return;

    const english = document.documentElement.lang.startsWith('en');
    if (!english && !flatpickr.l10ns.es) return;

    const common = {
        locale: {
            ...(english ? flatpickr.l10ns.default : flatpickr.l10ns.es),
            firstDayOfWeek: 1,
            yearAriaLabel: english ? 'Year' : 'Año',
            monthAriaLabel: english ? 'Month' : 'Mes',
            hourAriaLabel: english ? 'Hour' : 'Hora',
            minuteAriaLabel: english ? 'Minute' : 'Minuto',
        },
        disableMobile: true,
        time_24hr: true,
    };

    function connect(field, visible, sync) {
        visible.lang = document.documentElement.lang;
        visible.id = field.id ? `${field.id}-calendar` : '';
        if (field.id) {
            document.querySelectorAll(`label[for="${CSS.escape(field.id)}"]`).forEach(label => {
                label.htmlFor = visible.id;
            });
        }
        field.addEventListener('input', sync);
        field.form?.addEventListener('reset', () => setTimeout(sync, 0));
    }

    document.querySelectorAll('input[type="date"], input[type="datetime-local"]').forEach(field => {
        if (field.disabled || field.readOnly) return;
        const time = field.type === 'datetime-local';
        const format = time ? 'Y-m-d\\TH:i' : 'Y-m-d';
        const picker = flatpickr(field, {
            ...common,
            dateFormat: format,
            altInput: true,
            altFormat: time ? 'd/m/Y H:i' : 'd/m/Y',
            enableTime: time,
            allowInput: true,
            minDate: field.min || undefined,
            maxDate: field.max || undefined,
            appendTo: field.closest('.modal-content') || document.body,
        });
        picker.altInput.placeholder = (english ? 'DD/MM/YYYY' : 'DD/MM/AAAA') + (time ? ' HH:mm' : '');
        connect(field, picker.altInput, () => {
            const current = picker.selectedDates[0];
            if (field.value !== (current ? picker.formatDate(current, format) : '')) {
                picker.setDate(field.value, false);
            }
        });
    });

    if (!window.monthSelectPlugin) return;
    const monthDate = value => value ? new Date(`${value}-01T00:00:00`) : undefined;
    document.querySelectorAll('select[data-selector-mes]').forEach(field => {
        // Keep the original options as the source of valid months and the submitted ISO value.
        const visible = document.createElement('input');
        visible.className = field.className;
        visible.placeholder = field.options[0].text;
        visible.required = field.required;
        visible.disabled = field.disabled;
        field.after(visible);
        const firstMonth = () => monthDate(Array.from(field.options).find(o => o.value && !o.disabled)?.value);
        const picker = flatpickr(visible, {
            ...common,
            defaultDate: monthDate(field.value),
            minDate: firstMonth(),
            maxDate: monthDate(field.options[field.options.length - 1].value),
            plugins: [new monthSelectPlugin({ dateFormat: 'F Y', shorthand: true })],
            onChange(dates, text, instance) {
                field.value = dates.length ? instance.formatDate(dates[0], 'Y-m') : '';
                field.dispatchEvent(new Event('change', { bubbles: true }));
            },
        });
        field.hidden = true;
        connect(field, visible, () => {
            picker.set('minDate', firstMonth());
            picker.setDate(monthDate(field.value) || '', false);
        });
    });
})();
