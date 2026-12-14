const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function apiFetch(url, options = {}) {
    const method  = (options.method || 'GET').toUpperCase();
    const headers = { 'Accept': 'application/json', ...(options.headers || {}) };

    if (options.body && !(options.body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
    }
    if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
        headers['X-CSRF-Token'] = csrfToken();
    }

    const res = await fetch(url, { ...options, method, headers, credentials: 'same-origin' });

    if (res.status === 401) {              // session expired or not logged in
        location.href = 'login.php?expired=1';
        return;
    }
    const data = await res.json().catch(() => null);
    if (!res.ok) {
        throw new Error(data?.error?.message ?? res.statusText);
    }
    return data;
}

// usage
await apiFetch('api/loans.php', { method: 'POST', body: JSON.stringify({ item_id: 12, person_id: 3 }) });