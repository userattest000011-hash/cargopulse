// Minimal API client for CargoPulse
const API = (() => {
  let csrfToken = null;

  function setCsrf(token) {
    if (token) csrfToken = token;
  }

  function getCsrf() {
    return csrfToken;
  }

  async function request(path, options = {}) {
    const opts = {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(options.headers || {}),
      },
    };

    if (options.body) {
      opts.body = JSON.stringify(options.body);
    }

    // Attach CSRF for state-changing requests
    const method = (opts.method || 'GET').toUpperCase();
    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method) && csrfToken) {
      opts.headers['X-CSRF-Token'] = csrfToken;
    }

    let res;
    try {
      res = await fetch(path, opts);
    } catch (err) {
      const e = new Error('Network error. Please check your connection.');
      e.cause = err;
      e.status = 0;
      throw e;
    }

    const text = await res.text();
    let data;
    try {
      data = text ? JSON.parse(text) : {};
    } catch {
      const e = new Error('Server returned an invalid response.');
      e.status = res.status;
      e.raw = text;
      throw e;
    }

    if (data && data.csrf_token) {
      csrfToken = data.csrf_token;
    }

    if (!res.ok || data.ok === false) {
      const e = new Error(data.error || `Request failed (${res.status})`);
      e.status = res.status;
      e.data = data;
      throw e;
    }

    return data;
  }

  return {
    get: (path) => request(path),
    post: (path, body) => request(path, { method: 'POST', body }),
    put: (path, body) => request(path, { method: 'PUT', body }),
    del: (path, body) => request(path, { method: 'DELETE', body }),
    setCsrf,
    getCsrf,
    request,
  };
})();

window.API = API;
