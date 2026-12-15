import { reactive } from 'vue';

export const auth = reactive({
    token: localStorage.getItem('token'),
    user: JSON.parse(localStorage.getItem('user') || 'null'),
});

export function setSession(token, user) {
    auth.token = token;
    auth.user = user;
    token ? localStorage.setItem('token', token) : localStorage.removeItem('token');
    user ? localStorage.setItem('user', JSON.stringify(user)) : localStorage.removeItem('user');
}

export class ApiError extends Error {
    constructor(message, status, errors) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}

/** Appel de l'API. Lève ApiError (message lisible) ; status 0 = pas de réseau. */
export async function api(method, url, body, opts = {}) {
    // Langue de l'écran : les messages d'erreur du serveur reviennent en français ou en arabe
    const headers = { Accept: 'application/json', 'Accept-Language': localStorage.getItem('locale') || 'fr' };
    if (auth.token) headers.Authorization = `Bearer ${auth.token}`;
    let payload;
    if (body instanceof FormData) payload = body;
    else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    let res;
    try {
        res = await fetch(`/api/${url.replace(/^\//, '')}`, { method, headers, body: payload, signal: opts.signal });
    } catch (e) {
        throw new ApiError('Pas de réseau', 0);
    }

    if (res.status === 401) {
        setSession(null, null);
        location.href = '/connexion';
        throw new ApiError('Session expirée', 401);
    }
    if (res.status === 204) return null;
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = data.errors ? Object.values(data.errors).flat()[0] : null;
        throw new ApiError(first || data.message || `Erreur ${res.status}`, res.status, data.errors);
    }
    return data;
}

export const get = (url, params) => {
    const q = params ? '?' + new URLSearchParams(Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '')) : '';
    return api('GET', url + q);
};
export const post = (url, body) => api('POST', url, body ?? {});
export const put = (url, body) => api('PUT', url, body ?? {});

export function aRole(...roles) {
    const r = auth.user?.role;
    return r === 'admin' || roles.includes(r);
}
