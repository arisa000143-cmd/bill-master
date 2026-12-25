const Api = (() => {
  const BASE = '/api/v1';

  const getToken = () => sessionStorage.getItem('bm_access_token') || localStorage.getItem('bm_access_token');
  const getBusinessId = () => localStorage.getItem('bm_business_id');

  const setTokens = (tokens) => {
    if (!tokens) {
      sessionStorage.removeItem('bm_access_token');
      localStorage.removeItem('bm_access_token');
      localStorage.removeItem('bm_refresh_token');
      return;
    }
    sessionStorage.setItem('bm_access_token', tokens.access_token);
    localStorage.setItem('bm_access_token', tokens.access_token);
    if (tokens.refresh_token) {
      localStorage.setItem('bm_refresh_token', tokens.refresh_token);
    }
  };

  const setBusinessId = (id) => {
    if (id) {
      localStorage.setItem('bm_business_id', String(id));
    } else {
      localStorage.removeItem('bm_business_id');
    }
  };

  async function request(method, path, body = null, useBusiness = true) {
    const headers = { 'Accept': 'application/json' };
    const token = getToken();
    if (token) {
      headers['Authorization'] = `Bearer ${token}`;
    }
    const bizId = getBusinessId();
    if (useBusiness && bizId) {
      headers['X-Business-Id'] = bizId;
    }

    const opts = { method, headers };
    if (body !== null && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    } else if (body instanceof FormData) {
      opts.body = body;
    }

    const res = await fetch(`${BASE}${path}`, opts);
    const data = await res.json().catch(() => ({ success: false, message: 'Invalid server response' }));
    if (!res.ok || data.success === false) {
      const err = new Error(data.message || `Request failed (${res.status})`);
      err.status = res.status;
      err.code = data.error?.code;
      err.details = data.error?.details;
      throw err;
    }
    return data;
  }

  async function fetchBlob(path) {
    const headers = {};
    const token = getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const bizId = getBusinessId();
    if (bizId) headers['X-Business-Id'] = bizId;

    const res = await fetch(`${BASE}${path}`, { headers });
    if (!res.ok) {
      throw new Error(`Failed to fetch (${res.status})`);
    }
    return res.blob();
  }

  return {
    getToken,
    setTokens,
    getBusinessId,
    setBusinessId,
    get: (p, b = true) => request('GET', p, null, b),
    post: (p, body, b = true) => request('POST', p, body, b),
    put: (p, body, b = true) => request('PUT', p, body, b),
    patch: (p, body, b = true) => request('PATCH', p, body, b),
    del: (p, b = true) => request('DELETE', p, null, b),
    fetchBlob,
  };
})();
