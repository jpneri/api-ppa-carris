window.AdminApi = (function () {
  const TOKEN_KEY = 'ppa_admin_jwt';
  const ADMIN_KEY = 'ppa_admin_user';

  function apiBase() {
    return (window.PPA_ADMIN && window.PPA_ADMIN.apiBase) || '/api/admin/v1';
  }

  function getToken() { return sessionStorage.getItem(TOKEN_KEY); }
  function setToken(t) { sessionStorage.setItem(TOKEN_KEY, t); }
  function clearAuth() {
    sessionStorage.removeItem(TOKEN_KEY);
    sessionStorage.removeItem(ADMIN_KEY);
  }
  function setAdmin(a) { sessionStorage.setItem(ADMIN_KEY, JSON.stringify(a || {})); }
  function getAdmin() {
    try { return JSON.parse(sessionStorage.getItem(ADMIN_KEY) || '{}'); } catch (e) { return {}; }
  }

  async function request(method, path, body, opts) {
    opts = opts || {};
    const headers = { 'Accept': 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const token = getToken();
    if (token && !opts.noAuth) headers['Authorization'] = 'Bearer ' + token;
    const res = await fetch(apiBase() + path, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    const text = await res.text();
    let data = null;
    try { data = text ? JSON.parse(text) : null; } catch (e) { data = { message: text }; }
    if (!res.ok) {
      if (res.status === 401 && !opts.noAuth) {
        clearAuth();
        if (!location.pathname.endsWith('/admin/login')) {
          location.href = ((window.PPA_ADMIN && window.PPA_ADMIN.basePath) || '') + '/admin/login';
        }
      }
      const err = new Error((data && data.message) || ('Erro HTTP ' + res.status));
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  return {
    getToken, setToken, clearAuth, setAdmin, getAdmin,
    login: (email, password) => request('POST', '/auth/login', { email, password }, { noAuth: true }),
    logout: () => request('POST', '/auth/logout', {}),
    me: () => request('GET', '/auth/me'),
    get: (path) => request('GET', path),
    post: (path, body) => request('POST', path, body),
    put: (path, body) => request('PUT', path, body),
    patch: (path, body) => request('PATCH', path, body),
    del: (path) => request('DELETE', path),
  };
})();
