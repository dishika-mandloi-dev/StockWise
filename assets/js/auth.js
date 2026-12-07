/**
 * assets/js/auth.js
 * Vanilla JS Fetch handlers for Register, Login, Profile Update, and Password Change.
 */

(function () {
  'use strict';

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
  }

  function showAlert(box, message, type) {
    if (!box) return;
    box.textContent = message;
    box.className = 'alert-banner is-visible ' + (type || 'error');
  }

  async function postJson(url, payload) {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': getCsrfToken(),
      },
      body: JSON.stringify(payload),
    });
    return response.json();
  }

  // 1. Business & Admin Registration Form
  const registerForm = document.getElementById('registerForm');
  if (registerForm) {
    registerForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const alertBox = document.getElementById('formAlert');
      const btn = registerForm.querySelector('button[type="submit"]');
      const formData = Object.fromEntries(new FormData(registerForm).entries());
      formData.action = 'register';

      btn.disabled = true;
      try {
        const res = await postJson(registerForm.dataset.api, formData);
        if (res.success) {
          showAlert(alertBox, res.message || 'Registered successfully!', 'success');
          registerForm.reset();
          setTimeout(() => {
            window.location.href = registerForm.dataset.loginUrl;
          }, 1200);
        } else {
          showAlert(alertBox, res.error || 'Registration failed.', 'error');
        }
      } catch (err) {
        showAlert(alertBox, 'Network error while registering. Please try again.', 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }

  // 2. Common Login Form
  const loginForm = document.getElementById('loginForm');
  if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const alertBox = document.getElementById('formAlert');
      const btn = loginForm.querySelector('button[type="submit"]');
      const formData = Object.fromEntries(new FormData(loginForm).entries());
      formData.action = 'login';

      btn.disabled = true;
      try {
        const res = await postJson(loginForm.dataset.api, formData);
        if (res.success && res.data && res.data.redirect_url) {
          showAlert(alertBox, 'Login successful. Redirecting...', 'success');
          window.location.href = res.data.redirect_url;
        } else {
          showAlert(alertBox, res.error || 'Invalid credentials.', 'error');
        }
      } catch (err) {
        showAlert(alertBox, 'Network error while logging in.', 'error');
      } finally {
        btn.disabled = false;
      }
    });
  }

  // 3. Profile Update Form
  const profileForm = document.getElementById('profileForm');
  if (profileForm) {
    profileForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const alertBox = document.getElementById('profileAlert');
      const formData = Object.fromEntries(new FormData(profileForm).entries());
      formData.action = 'update_profile';

      try {
        const res = await postJson(profileForm.dataset.api, formData);
        showAlert(alertBox, res.success ? res.message : (res.error || 'Update failed.'), res.success ? 'success' : 'error');
        if (res.success && window.StockWiseUI) {
          window.StockWiseUI.toast(res.message, 'success');
          if (formData.theme_preference === 'light' || formData.theme_preference === 'dark') {
            document.documentElement.setAttribute('data-theme', formData.theme_preference);
            localStorage.setItem('sw_theme', formData.theme_preference);
          }
        }
      } catch (err) {
        showAlert(alertBox, 'Network error updating profile.', 'error');
      }
    });
  }

  // 4. Change Password Form
  const passwordForm = document.getElementById('passwordForm');
  if (passwordForm) {
    passwordForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const alertBox = document.getElementById('passwordAlert');
      const formData = Object.fromEntries(new FormData(passwordForm).entries());
      formData.action = 'change_password';

      try {
        const res = await postJson(passwordForm.dataset.api, formData);
        if (res.success) {
          showAlert(alertBox, res.message, 'success');
          passwordForm.reset();
          if (window.StockWiseUI) window.StockWiseUI.toast(res.message, 'success');
        } else {
          showAlert(alertBox, res.error || 'Password change failed.', 'error');
        }
      } catch (err) {
        showAlert(alertBox, 'Network error changing password.', 'error');
      }
    });
  }
})();
