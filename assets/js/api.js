/**
 * assets/js/api.js
 * Reusable Fetch API client attaching X-CSRF-Token and normalizing JSON errors.
 */

(function (global) {
  'use strict';

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  async function request(url, options) {
    const opts = Object.assign({ method: 'GET', headers: {} }, options || {});
    opts.headers = Object.assign(
      {
        Accept: 'application/json',
        'X-CSRF-Token': getCsrfToken(),
      },
      opts.headers
    );

    const response = await fetch(url, opts);
    let data = null;

    try {
      data = await response.json();
    } catch (e) {
      data = { success: false, error: 'Unexpected server response (' + response.status + ').' };
    }

    if (!response.ok && data && data.success === undefined) {
      data.success = false;
      data.error = data.error || 'Request failed with status ' + response.status;
    }

    return data;
  }

  global.StockWiseAPI = {
    get(url) {
      return request(url, { method: 'GET' });
    },
    post(url, payload) {
      return request(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload || {}),
      });
    },
  };
})(window);
