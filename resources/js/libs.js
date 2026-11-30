window.libs = {
    chart: async () => (await import('chart.js/auto')).default,
    swal: async () => (await import('sweetalert2')).default,
    select: async () => {
        await import('tom-select/dist/css/tom-select.css');
        return (await import('tom-select')).default;
    },
    datepicker: async () => {
        await import('flatpickr/dist/flatpickr.css');
        return (await import('flatpickr')).default;
    },
};
