<script>
(function () {
    const input = document.getElementById(@json($inputId ?? 'contact_number'));
    if (!input) return;

    function formatNumber(value) {
        const digits = value.replace(/\D/g, '').slice(0, 11);
        if (!digits) return '09';
        const normalized = digits.startsWith('09') ? digits : '09' + digits.replace(/^0*/, '').slice(0, 9);
        if (normalized.length <= 4) return normalized;
        if (normalized.length <= 7) return normalized.slice(0, 4) + '-' + normalized.slice(4);
        return normalized.slice(0, 4) + '-' + normalized.slice(4, 7) + '-' + normalized.slice(7);
    }

    input.addEventListener('input', function () {
        const formatted = formatNumber(input.value);
        if (formatted !== input.value) {
            const digitCount = input.value.slice(0, input.selectionStart).replace(/\D/g, '').length;
            input.value = formatted;
            const position = digitCount + (digitCount > 4 ? 1 : 0) + (digitCount > 7 ? 1 : 0);
            input.setSelectionRange(position, position);
        }
    });
    input.value = formatNumber(input.value);
})();
</script>
