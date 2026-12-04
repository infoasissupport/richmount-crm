<script>
    // Render ISO-8601 UTC timestamps in the viewer's local device timezone.
    window.formatLocalDateTime = function(iso, style = 'datetime') {
        if (!iso) return '';
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) return '';

        const day = new Intl.DateTimeFormat('en-GB', { day: '2-digit' }).format(date);
        const month = new Intl.DateTimeFormat('en-GB', { month: 'short' }).format(date);
        const year = new Intl.DateTimeFormat('en-GB', { year: 'numeric' }).format(date);
        const time = new Intl.DateTimeFormat('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            hour12: true,
        }).format(date);

        switch (style) {
            case 'time':
                return time;
            case 'time_sec':
                return new Intl.DateTimeFormat('en-US', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: true,
                }).format(date);
            case 'date':
                return `${day} ${month} ${year}`;
            case 'short':
                return `${day} ${month} · ${time}`;
            case 'dot':
                return `${day} ${month} ${year} · ${time}`;
            case 'datetime':
            default:
                return `${day} ${month} ${year}, ${time}`;
        }
    };

    window.hydrateLocalDateTimes = function(root = document) {
        if (!root || typeof root.querySelectorAll !== 'function') return;
        root.querySelectorAll('time[data-local-dt]').forEach((el) => {
            const iso = el.getAttribute('datetime');
            if (!iso) return;
            const style = el.getAttribute('data-local-dt') || 'datetime';
            const formatted = window.formatLocalDateTime(iso, style);
            if (formatted) {
                el.textContent = formatted;
            }
        });
        root.querySelectorAll('[data-local-dt-title][data-local-dt-iso]').forEach((el) => {
            const formatted = window.formatLocalDateTime(el.getAttribute('data-local-dt-iso'), 'datetime');
            if (formatted) {
                el.setAttribute('title', el.getAttribute('data-local-dt-title').replace('{dt}', formatted));
            }
        });
    };

    document.addEventListener('DOMContentLoaded', function() {
        window.hydrateLocalDateTimes(document);
    });
</script>
