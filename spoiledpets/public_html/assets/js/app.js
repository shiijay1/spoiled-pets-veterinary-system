document.addEventListener('DOMContentLoaded', () => {
    const cookieNotice = document.getElementById('cookieNotice');
    const cookieDismiss = document.getElementById('cookieNoticeDismiss');
    if (cookieNotice && cookieDismiss) {
        const hasDismissedCookieNotice = document.cookie.split('; ').some(cookie => cookie.startsWith('spoiledpets_cookie_notice='));
        if (!hasDismissedCookieNotice) cookieNotice.hidden = false;
        cookieDismiss.addEventListener('click', () => {
            const secure = window.location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = `spoiledpets_cookie_notice= dismissed; Max-Age=${60 * 60 * 24 * 180}; Path=/; SameSite=Lax${secure}`;
            cookieNotice.hidden = true;
        });
    }
    
    const statusSelects = document.querySelectorAll('form.inline-form select[name="status"]');

    statusSelects.forEach((select) => {
        const current = select.closest('tr')?.querySelector('.status-pill')?.textContent?.trim();
        if (current) {
            select.value = current;
        }
    });
    document.querySelectorAll('form').forEach((form) => {
        const dateInput = form.querySelector('input[name="appointment_date"]');
        const timeInput = form.querySelector('input[name="appointment_time"]');
        if (!dateInput || !timeInput) return;

        const updateTimeLimits = () => {
            const now = new Date();
            const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
            timeInput.max = '17:00';
            const currentTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
            timeInput.min = dateInput.value === today && currentTime > '08:00' ? currentTime : '08:00';
                if (dateInput.value && new Date(dateInput.value + 'T12:00:00').getDay() === 0) {
                dateInput.setCustomValidity('The clinic is closed on Sundays. Please choose another date.');
            } else {
                dateInput.setCustomValidity('');
            }
        };
        
        dateInput.addEventListener('change', () => {
            updateTimeLimits();
            if (!dateInput.checkValidity()) dateInput.reportValidity();
        });
        updateTimeLimits();
    });
});
