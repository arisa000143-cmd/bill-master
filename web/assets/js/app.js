(() => {
  const state = {
    user: null,
    plan: null,
    businesses: [],
    currentPage: 'dashboard',
    deferredPrompt: null,
  };

  const $ = (sel) => document.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = (v) => `₹${Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

  function toast(msg, type = 'success') {
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = msg;
    $('#toastContainer').appendChild(el);
    setTimeout(() => el.remove(), 3500);
  }

  function openModal(title, html) {
    $('#modalTitle').textContent = title;
    $('#modalBody').innerHTML = html;
    $('#modalBackdrop').classList.remove('hidden');
  }

  function closeModal() {
    $('#modalBackdrop').classList.add('hidden');
    $('#modalBody').innerHTML = '';
  }

  function initTheme() {
    const saved = localStorage.getItem('bm_theme') || 'light';
    document.documentElement.setAttribute('data-theme', saved);
    const label = saved === 'dark' ? 'Light Mode' : 'Dark Mode';
    $('#themeToggleBtn').textContent = label;
    $('#themeToggleAuth').textContent = label;
  }

  function toggleTheme() {
    const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    localStorage.setItem('bm_theme', next);
    initTheme();
  }

  function updateNetworkStatus() {
    const online = navigator.onLine;
    $('#networkBanner').classList.toggle('hidden', online);
    const badge = $('#networkBadge');
    badge.textContent = online ? 'Online' : 'Offline';
    badge.className = `badge ${online ? 'badge-success' : 'badge-warning'}`;
  }

  async function bootstrap() {
    initTheme();
    updateNetworkStatus();
    window.addEventListener('online', updateNetworkStatus);
    window.addEventListener('offline', updateNetworkStatus);

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/service-worker.js').catch(() => {});
    }

    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      state.deferredPrompt = e;
      $('#installPwaBtn').classList.remove('hidden');
    });

    $('#installPwaBtn').addEventListener('click', async () => {
      if (!state.deferredPrompt) return;
      state.deferredPrompt.prompt();
      await state.deferredPrompt.userChoice;
      state.deferredPrompt = null;
      $('#installPwaBtn').classList.add('hidden');
    });

    bindGlobalEvents();

    if (!Api.getToken()) {
      showAuth();
      return;
    }

    try {
      await loadSession();
    } catch {
      Api.setTokens(null);
      showAuth();
    }
  }

  function showAuth() {
    $('#appShell').classList.add('hidden');
    $('#authView').classList.remove('hidden');
  }

  function getActiveBusiness() {
    const id = Api.getBusinessId();
    return state.businesses.find((b) => String(b.id) === String(id)) || state.businesses[0] || null;
  }

  function isBizGstRegistered() {
    const b = getActiveBusiness();
    return Number(b?.gst_registered) === 1;
  }

  function normalizePhone(raw) {
    let digits = String(raw || '').replace(/\D+/g, '');
    if (digits.length > 10 && digits.startsWith('91')) digits = digits.slice(2);
    if (digits.length > 10 && digits.startsWith('0')) digits = digits.replace(/^0+/, '');
    return digits;
  }

  async function loadSession() {
    const res = await Api.get('/auth/me', false);
    state.user = res.data.user;
    state.plan = res.data.plan;
    state.businesses = res.data.businesses || [];

    $('#authView').classList.add('hidden');
    $('#appShell').classList.remove('hidden');
    $('#userNameLabel').textContent = state.user.name;
    $('#userPlanLabel').textContent = 'All Features Free';
    $('#adminNavBtn').classList.toggle('hidden', state.user.system_role !== 'super_admin');

    renderBusinessSelect();
    if (state.businesses.length === 0) {
      promptCreateBusiness(true);
    } else {
      navigate(state.currentPage);
    }
  }

  function renderBusinessSelect() {
    const sel = $('#businessSelect');
    sel.innerHTML = '';
    if (state.businesses.length === 0) {
      sel.innerHTML = '<option value="">No business yet</option>';
      Api.setBusinessId(null);
      return;
    }
    let currentId = Api.getBusinessId();
    if (!state.businesses.some((b) => String(b.id) === String(currentId))) {
      currentId = String(state.businesses[0].id);
      Api.setBusinessId(currentId);
    }
    for (const b of state.businesses) {
      const opt = document.createElement('option');
      opt.value = b.id;
      opt.textContent = `${b.name} (${b.role})`;
      if (String(b.id) === String(currentId)) opt.selected = true;
      sel.appendChild(opt);
    }
  }

  function bindGlobalEvents() {
    $('#themeToggleBtn').addEventListener('click', toggleTheme);
    $('#themeToggleAuth').addEventListener('click', toggleTheme);
    $('#modalCloseBtn').addEventListener('click', closeModal);
    $('#openSidebarBtn').addEventListener('click', () => $('#sidebar').classList.add('open'));
    $('#closeSidebarBtn').addEventListener('click', () => $('#sidebar').classList.remove('open'));

    document.querySelectorAll('[data-auth-tab]').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('[data-auth-tab]').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        const tab = btn.dataset.authTab;
        $('#loginForm').classList.toggle('hidden', tab !== 'login');
        $('#registerForm').classList.toggle('hidden', tab !== 'register');
        $('#forgotForm').classList.toggle('hidden', tab !== 'forgot');
      });
    });

    $('#loginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const res = await Api.post('/auth/login', Object.fromEntries(fd), false);
        Api.setTokens(res.data.tokens);
        toast('Welcome back!');
        await loadSession();
      } catch (err) {
        toast(err.message, 'error');
      }
    });

    $('#registerForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const res = await Api.post('/auth/register', Object.fromEntries(fd), false);
        Api.setTokens(res.data.tokens);
        toast('Account created!');
        await loadSession();
      } catch (err) {
        toast(err.message, 'error');
      }
    });

    $('#forgotForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const res = await Api.post('/auth/forgot-password', Object.fromEntries(fd), false);
        const box = $('#resetTokenBox');
        box.classList.remove('hidden');
        box.textContent = res.data.reset_token_preview
          ? `Reset token (dev preview): ${res.data.reset_token_preview}`
          : res.message;
      } catch (err) {
        toast(err.message, 'error');
      }
    });

    $('#logoutBtn').addEventListener('click', async () => {
      try { await Api.post('/auth/logout', {}, false); } catch {}
      Api.setTokens(null);
      Api.setBusinessId(null);
      showAuth();
    });

    $('#businessSelect').addEventListener('change', (e) => {
      Api.setBusinessId(e.target.value);
      navigate(state.currentPage);
    });

    $('#newBusinessBtn').addEventListener('click', () => promptCreateBusiness(false));

    document.querySelectorAll('.nav-item[data-page]').forEach((btn) => {
      btn.addEventListener('click', () => {
        $('#sidebar').classList.remove('open');
        navigate(btn.dataset.page);
      });
    });
  }

  function bindGstToggle(selectEl, gstinWrapEl, gstinInputEl) {
    const sync = () => {
      const isYes = selectEl.value === '1';
      gstinWrapEl.classList.toggle('hidden', !isYes);
      gstinInputEl.required = isYes;
      if (!isYes) gstinInputEl.value = '';
    };
    selectEl.addEventListener('change', sync);
    sync();
  }

  function promptCreateBusiness(required = false) {
    openModal('Create New Business', `
      <form id="createBizForm" class="auth-form">
        <div class="form-grid">
          <label>Business Name *<input name="name" required placeholder="Sharma Traders"></label>
          <label>State<input name="state" placeholder="Maharashtra"></label>
          <label>GST Registered *
            <select name="gst_registered" id="createBizGstReg">
              <option value="0">NO (Non-GST)</option>
              <option value="1">YES (GST Registered)</option>
            </select>
          </label>
          <label id="createBizGstinWrap" class="hidden">GSTIN *<input name="gstin" id="createBizGstin" placeholder="27AAPFU0939F1ZV"></label>
          <label>Phone<input name="phone" placeholder="9876543210"></label>
          <label>Email<input name="email" type="email" placeholder="billing@sharmatraders.com"></label>
          <label>Invoice Prefix<input name="invoice_prefix" value="BM" maxlength="20"></label>
          <label>Starting Invoice Number<input name="starting_invoice_number" type="number" min="1" value="1"></label>
        </div>
        <label>Address<textarea name="address" rows="2"></textarea></label>
        <button type="submit" class="btn btn-primary">${required ? 'Create Business & Continue' : 'Create Business'}</button>
      </form>
    `);
    bindGstToggle($('#createBizGstReg'), $('#createBizGstinWrap'), $('#createBizGstin'));
    $('#createBizForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const fd = new FormData(e.target);
        const body = Object.fromEntries(fd);
        body.gst_registered = Number(body.gst_registered) === 1 ? 1 : 0;
        body.starting_invoice_number = Math.max(1, Number(body.starting_invoice_number || 1));
        body.invoice_prefix = (body.invoice_prefix || 'BM').trim() || 'BM';
        if (!body.gst_registered) body.gstin = '';
        const res = await Api.post('/businesses', body, false);
        Api.setBusinessId(res.data.id);
        closeModal();
        toast('Business created!');
        await loadSession();
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  function navigate(page) {
    if (page === 'subscriptions') page = 'dashboard';
    state.currentPage = page;
    document.querySelectorAll('.nav-item[data-page]').forEach((b) => {
      b.classList.toggle('active', b.dataset.page === page);
    });
    const titles = {
      dashboard: 'Dashboard',
      invoices: 'Invoices & Billing',
      customers: 'Customers',
      products: 'Products & Inventory',
      purchases: 'Purchases & Suppliers',
      expenses: 'Expenses',
      payments: 'Payments',
      reports: 'Accounting Reports',
      settings: 'Business Settings',
      admin: 'Super Admin Panel',
    };
    $('#pageTitle').textContent = titles[page] || 'BILL MASTER';

    if (state.businesses.length === 0 && page !== 'admin') {
      $('#mainContent').innerHTML = `<div class="card"><p>Please create a business first to access ${esc(titles[page])}.</p></div>`;
      return;
    }

    const loaders = {
      dashboard: renderDashboard,
      invoices: renderInvoices,
      customers: renderCustomers,
      products: renderProducts,
      purchases: renderPurchases,
      expenses: renderExpenses,
      payments: renderPayments,
      reports: renderReports,
      settings: renderSettings,
      admin: renderAdmin,
    };
    (loaders[page] || renderDashboard)();
  }

  async function renderDashboard() {
    const main = $('#mainContent');
    main.innerHTML = '<div class="card">Loading dashboard...</div>';
    try {
      const res = await Api.get('/reports/dashboard');
      const d = res.data;
      const outstanding = d.outstanding_amount ?? d.pending_payments ?? 0;
      const overdueList = d.overdue_invoices || [];
      const overdueCount = d.overdue_count ?? overdueList.length;
      main.innerHTML = `
        <div class="grid-4">
          <div class="card"><div class="kpi-label">Today's Sales</div><div class="kpi-value">${money(d.today_sales)}</div></div>
          <div class="card"><div class="kpi-label">Total Sales</div><div class="kpi-value">${money(d.total_sales)}</div></div>
          <div class="card"><div class="kpi-label">Payments Received</div><div class="kpi-value" style="color:var(--success)">${money(d.payments_received)}</div></div>
          <div class="card"><div class="kpi-label">Pending Payments</div><div class="kpi-value" style="color:${Number(outstanding) > 0 ? 'var(--warning)' : 'inherit'}">${money(outstanding)}</div></div>
          <div class="card"><div class="kpi-label">Total Customers</div><div class="kpi-value">${Number(d.total_customers || 0)}</div></div>
          <div class="card"><div class="kpi-label">Overdue Invoices</div><div class="kpi-value" style="color:${overdueCount > 0 ? 'var(--danger)' : 'inherit'}">${overdueCount}</div></div>
          <div class="card"><div class="kpi-label">Low Stock Alerts</div><div class="kpi-value" style="color:${d.low_stock_count > 0 ? 'var(--danger)' : 'inherit'}">${Number(d.low_stock_count || 0)}</div></div>
          <div class="card"><div class="kpi-label">Monthly Est. Profit</div><div class="kpi-value">${money(d.monthly_estimated_profit)}</div></div>
        </div>
        ${overdueList.length > 0 ? `
        <div class="card" style="margin-bottom:20px;border-color:var(--danger);">
          <div class="card-header">
            <h3 class="card-title" style="color:var(--danger);">Overdue Invoices (${overdueList.length})</h3>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Invoice #</th><th>Customer</th><th>Due Date</th><th>Grand Total</th><th>Balance Due</th><th>Actions</th></tr></thead>
              <tbody>
                ${overdueList.map((o) => `
                  <tr>
                    <td><strong>${esc(o.invoice_number)}</strong></td>
                    <td>${esc(o.customer_name)}${o.customer_phone ? ` <span style="color:var(--text-muted);font-size:12px;">(${esc(o.customer_phone)})</span>` : ''}</td>
                    <td><span class="badge badge-danger">${esc(o.due_date)}</span></td>
                    <td>${money(o.grand_total)}</td>
                    <td><strong>${money(o.balance_due)}</strong></td>
                    <td>
                      <button class="btn btn-sm btn-outline" onclick="window.__bm.viewInvoice(${o.id})">View</button>
                    </td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </div>
        ` : ''}
        <div class="grid-2">
          <div class="card">
            <div class="card-header"><h3 class="card-title">Sales Trend</h3></div>
            <canvas id="salesChart" height="160"></canvas>
          </div>
          <div class="card">
            <div class="card-header"><h3 class="card-title">Expense Trend</h3></div>
            <canvas id="expenseChart" height="160"></canvas>
          </div>
        </div>
        <div class="card">
          <div class="card-header"><h3 class="card-title">Recent Transactions</h3></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Invoice #</th><th>Customer</th><th>Type</th><th>Date</th><th>Total</th><th>Status</th></tr></thead>
              <tbody>
                ${(d.recent_transactions || []).map((t) => `
                  <tr>
                    <td><strong>${esc(t.invoice_number)}</strong></td>
                    <td>${esc(t.customer_name)}</td>
                    <td>${esc(t.invoice_type)}</td>
                    <td>${esc(t.invoice_date)}</td>
                    <td>${money(t.grand_total)}</td>
                    <td><span class="badge badge-${t.payment_status === 'paid' ? 'success' : (t.payment_status === 'partial' ? 'warning' : 'danger')}">${esc(t.payment_status)}</span></td>
                  </tr>
                `).join('') || '<tr><td colspan="6">No transactions yet.</td></tr>'}
              </tbody>
            </table>
          </div>
        </div>
      `;
      drawBarChart('salesChart', d.sales_chart || [], '#2563eb');
      drawBarChart('expenseChart', d.expense_chart || [], '#dc2626');
    } catch (err) {
      main.innerHTML = `<div class="card">Error: ${esc(err.message)}</div>`;
    }
  }

  function drawBarChart(canvasId, series, color) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !canvas.getContext) return;
    const ctx = canvas.getContext('2d');
    const w = canvas.width = canvas.parentElement.clientWidth - 36;
    const h = canvas.height = 160;
    ctx.clearRect(0, 0, w, h);
    if (!series.length) {
      ctx.fillStyle = '#94a3b8';
      ctx.font = '13px sans-serif';
      ctx.fillText('No data yet', 12, 80);
      return;
    }
    const max = Math.max(...series.map((s) => Number(s.total)), 1);
    const barW = Math.max(12, Math.floor((w - 20) / series.length) - 8);
    series.forEach((s, i) => {
      const val = Number(s.total);
      const bh = Math.max(4, Math.round((val / max) * (h - 36)));
      const x = 10 + i * (barW + 8);
      const y = h - 22 - bh;
      ctx.fillStyle = color;
      ctx.fillRect(x, y, barW, bh);
      ctx.fillStyle = '#94a3b8';
      ctx.font = '10px sans-serif';
      ctx.fillText(String(s.date).slice(5), x, h - 6);
    });
  }

  async function downloadInvoicePdf(id, invoiceNumber) {
    const blob = await Api.fetchBlob(`/invoices/${id}/pdf`);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${String(invoiceNumber || 'Invoice_' + id).replace(/[^A-Za-z0-9_-]/g, '_')}.pdf`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
    return blob;
  }

  async function shareInvoiceWhatsApp(id, invoiceNumber, customerPhone, grandTotal, balanceDue) {
    const bizName = getActiveBusiness()?.name || 'BILL MASTER';
    const safeInv = String(invoiceNumber || `INV-${id}`);
    const filename = `${safeInv.replace(/[^A-Za-z0-9_-]/g, '_')}.pdf`;
    const summaryText = `Hello from ${bizName},\nInvoice: ${safeInv}\nTotal: ${money(grandTotal)}\nBalance Due: ${money(balanceDue)}\nThank you for your business!`;

    try {
      const blob = await Api.fetchBlob(`/invoices/${id}/pdf`);
      const pdfFile = new File([blob], filename, { type: 'application/pdf' });

      if (navigator.share && navigator.canShare && navigator.canShare({ files: [pdfFile] })) {
        await navigator.share({
          title: `Invoice ${safeInv}`,
          text: summaryText,
          files: [pdfFile],
        });
        toast('Shared invoice PDF!');
        return;
      }

      // Fallback: download PDF and open WhatsApp chat without claiming PDF is attached
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 5000);

      const digits = normalizePhone(customerPhone);
      const waDigits = digits.length === 10 ? `91${digits}` : digits;
      const waUrl = waDigits
        ? `https://wa.me/${waDigits}?text=${encodeURIComponent(summaryText)}`
        : `https://wa.me/?text=${encodeURIComponent(summaryText)}`;
      window.open(waUrl, '_blank', 'noopener');
      toast('PDF downloaded and WhatsApp opened.');
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      toast(err.message || 'Failed to share invoice.', 'error');
    }
  }

  async function renderInvoices() {
    const main = $('#mainContent');
    const gstBiz = isBizGstRegistered();
    main.innerHTML = `
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Invoices &amp; Billing</h3>
          <button id="newInvoiceBtn" class="btn btn-primary">+ Create Bill</button>
        </div>
        <div class="toolbar">
          <input id="invSearch" placeholder="Search invoice #, customer, phone...">
          <select id="invTypeFilter" style="max-width:190px">
            <option value="">All Types</option>
            ${gstBiz ? '<option value="gst_invoice">GST Invoice</option>' : ''}
            <option value="non_gst_invoice">Non-GST Invoice</option>
            <option value="estimate">Estimate / Quotation</option>
            <option value="proforma">Proforma</option>
            <option value="sales_return">Sales Return</option>
            <option value="credit_note">Credit Note</option>
            <option value="debit_note">Debit Note</option>
          </select>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Invoice #</th><th>Customer</th><th>Type</th><th>Date</th><th>Grand Total</th><th>Balance</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody id="invTbody"><tr><td colspan="8">Loading...</td></tr></tbody>
          </table>
        </div>
      </div>
    `;

    const load = async () => {
      const q = encodeURIComponent($('#invSearch').value.trim());
      const t = encodeURIComponent($('#invTypeFilter').value);
      const res = await Api.get(`/invoices?search=${q}&invoice_type=${t}`);
      $('#invTbody').innerHTML = (res.data || []).map((i) => `
        <tr>
          <td><strong>${esc(i.invoice_number)}</strong></td>
          <td>${esc(i.customer_name)}</td>
          <td>${esc(i.invoice_type)}</td>
          <td>${esc(i.invoice_date)}</td>
          <td>${money(i.grand_total)}</td>
          <td>${money(i.balance_due)}</td>
          <td><span class="badge badge-${i.payment_status === 'paid' ? 'success' : (i.payment_status === 'partial' ? 'warning' : 'danger')}">${esc(i.payment_status)}</span></td>
          <td>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.viewInvoice(${i.id})">View</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.downloadPdf(${i.id}, '${esc(i.invoice_number)}')">PDF</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'a4')">A4</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'thermal')">80mm</button>
            <button class="btn btn-sm btn-success" onclick="window.__bm.shareWhatsApp(${i.id}, '${esc(i.invoice_number)}', '${esc(i.customer_phone || '')}', ${Number(i.grand_total || 0)}, ${Number(i.balance_due || 0)})">WhatsApp</button>
            ${Number(i.balance_due) > 0 ? `<button class="btn btn-sm btn-primary" onclick="window.__bm.recordPayment(${i.id}, ${i.customer_id}, '${esc(i.invoice_number)}', ${Number(i.balance_due)})">Pay</button>` : ''}
          </td>
        </tr>
      `).join('') || '<tr><td colspan="8">No invoices found.</td></tr>';
    };

    $('#invSearch').addEventListener('input', load);
    $('#invTypeFilter').addEventListener('change', load);
    $('#newInvoiceBtn').addEventListener('click', () => openCreateInvoiceModal(load));
    await load();
  }

  function openCustomerModal(customer = null, onSaved = null) {
    const isEdit = Boolean(customer);
    openModal(isEdit ? `Edit Customer: ${customer.name}` : 'Add Customer', `
      <form id="custForm" class="auth-form">
        <label>Name *<input name="name" required value="${esc(customer?.name || '')}" placeholder="Customer Full Name"></label>
        <label>Phone Number *<input name="phone" required value="${esc(customer?.phone || '')}" placeholder="9876543210"></label>
        <label>Address *<textarea name="address" rows="2" required placeholder="Full address">${esc(customer?.address || '')}</textarea></label>
        <button type="submit" class="btn btn-primary">${isEdit ? 'Update Customer' : 'Save Customer'}</button>
      </form>
    `);
    $('#custForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const body = {
        name: String(fd.get('name') || '').trim(),
        phone: String(fd.get('phone') || '').trim(),
        address: String(fd.get('address') || '').trim(),
      };
      try {
        const res = isEdit
          ? await Api.put(`/customers/${customer.id}`, body)
          : await Api.post('/customers', body);
        closeModal();
        toast(isEdit ? 'Customer updated!' : 'Customer added!');
        if (onSaved) onSaved(res.data);
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  async function openCreateInvoiceModal(onDone) {
    const [custRes, prodRes] = await Promise.all([Api.get('/customers?per_page=200'), Api.get('/products?per_page=200')]);
    let customers = custRes.data || [];
    const products = prodRes.data || [];
    const gstRegistered = isBizGstRegistered();

    openModal('Create Simple Bill', `
      <form id="createInvForm" class="auth-form">
        <!-- Step 1: Select Customer -->
        <div class="step-section">
          <div class="step-title">
            <span>1. Select Customer</span>
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
              <button type="button" id="walkInCustBtn" class="btn btn-sm btn-outline">Walk-in Customer</button>
              <button type="button" id="quickAddCustBtn" class="btn btn-sm btn-outline">+ New Customer</button>
            </div>
          </div>
          <div class="form-grid">
            <label>Filter Customer<input id="invCustFilter" type="text" placeholder="Type name or phone..."></label>
            <label>Customer *
              <select name="customer_id" id="invCustomerSelect" required></select>
            </label>
          </div>
          <div id="quickCustBox" class="hidden" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border);">
            <div class="form-grid">
              <label>Name *<input id="qcName" placeholder="Customer Name"></label>
              <label>Phone Number *<input id="qcPhone" placeholder="9876543210"></label>
              <label>Address *<input id="qcAddress" placeholder="Address"></label>
            </div>
            <div style="display:flex;gap:8px;margin-top:8px;">
              <button type="button" id="qcSaveBtn" class="btn btn-sm btn-primary">Save &amp; Select</button>
              <button type="button" id="qcCancelBtn" class="btn btn-sm btn-outline">Cancel</button>
            </div>
          </div>
        </div>

        <!-- Step 2 & 3: Items & Quantity -->
        <div class="step-section">
          <div class="step-title">
            <span>2-3. Pick / Search Items &amp; Quantity</span>
            <button type="button" id="addInvRowBtn" class="btn btn-sm btn-outline">+ Add Item</button>
          </div>
          <input id="invProdSearch" type="text" placeholder="Filter product dropdown by name..." style="margin-bottom:10px;">
          <div id="invItemsWrap"></div>
        </div>

        <!-- Step 4 & 5: Optional Discount & GST / Non-GST -->
        <div class="step-section">
          <div class="step-title">
            <span>4-5. Discount &amp; Tax Type</span>
            ${gstRegistered ? '' : '<span class="badge badge-neutral">Non-GST Registered Business</span>'}
          </div>
          <div class="form-grid">
            <label>Discount Type
              <select name="discount_type" id="invDiscType">
                <option value="flat">Flat (₹)</option>
                <option value="percent">Percent (%)</option>
              </select>
            </label>
            <label>Discount Value<input type="number" step="0.01" min="0" name="discount_value" id="invDiscVal" value="0"></label>
            ${gstRegistered ? `
              <label>Bill Type *
                <select name="invoice_type" id="invTypeSelect">
                  <option value="gst_invoice">GST Invoice</option>
                  <option value="non_gst_invoice">Non-GST Invoice</option>
                  <option value="estimate">Estimate / Quotation</option>
                  <option value="proforma">Proforma Invoice</option>
                </select>
              </label>
            ` : '<input type="hidden" name="invoice_type" id="invTypeSelect" value="non_gst_invoice">'}
            <label>Bill Date *<input type="date" name="invoice_date" value="${new Date().toISOString().slice(0, 10)}" required></label>
          </div>
        </div>

        <!-- Step 6: Live Total Calculation -->
        <div class="totals-box" id="invLiveTotals">
          <div class="totals-row"><span>Subtotal</span><strong id="ltSubtotal">₹0.00</strong></div>
          <div class="totals-row"><span>Discount</span><span id="ltDiscount">-₹0.00</span></div>
          <div class="totals-row ${gstRegistered ? '' : 'hidden'}" id="ltTaxRow"><span>Total GST</span><span id="ltTax">₹0.00</span></div>
          <div class="totals-row grand"><span>Grand Total</span><span id="ltGrand">₹0.00</span></div>
          <div class="totals-row"><span>Balance Due</span><strong id="ltBalance">₹0.00</strong></div>
        </div>

        <!-- Step 7 & 8: Amount Received & Payment Method -->
        <div class="step-section">
          <div class="step-title">
            <span>7-8. Amount Received &amp; Payment Method</span>
            <button type="button" id="invFullPaidBtn" class="btn btn-sm btn-outline">Mark Full Paid</button>
          </div>
          <div class="form-grid">
            <label>Amount Received (₹)<input type="number" step="0.01" min="0" name="amount_paid" id="invAmountPaid" value="0"></label>
            <label>Payment Method
              <select name="payment_method" id="invPayMethod">
                <option value="cash">Cash</option>
                <option value="upi">UPI</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="card">Card</option>
                <option value="cheque">Cheque</option>
                <option value="split">Split Payment (Cash + UPI)</option>
              </select>
            </label>
          </div>
          <div id="splitPayWrap" class="form-grid hidden" style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border);">
            <label>Cash Amount (₹)<input type="number" step="0.01" min="0" id="invSplitCash" value="0"></label>
            <label>UPI Amount (₹)<input type="number" step="0.01" min="0" id="invSplitUpi" value="0"></label>
          </div>
        </div>

        <!-- Step 9: Save Bill -->
        <button type="submit" class="btn btn-primary btn-block">9. Save Bill</button>
      </form>
    `);

    const populateCustomers = (filterText = '', selectedId = null) => {
      const sel = $('#invCustomerSelect');
      const q = filterText.trim().toLowerCase();
      const filtered = customers.filter((c) => !q || String(c.name).toLowerCase().includes(q) || String(c.phone || '').includes(q));
      if (!filtered.length) {
        sel.innerHTML = '<option value="">No matching customer</option>';
        return;
      }
      sel.innerHTML = filtered.map((c) => `<option value="${c.id}">${esc(c.name)} (${esc(c.phone || 'N/A')})</option>`).join('');
      if (selectedId) sel.value = String(selectedId);
    };
    populateCustomers();

    $('#invCustFilter').addEventListener('input', (e) => populateCustomers(e.target.value));
    $('#walkInCustBtn').addEventListener('click', async () => {
      try {
        const res = await Api.post('/customers/walk-in', {});
        const wc = res.data;
        if (wc && !customers.some((c) => Number(c.id) === Number(wc.id))) {
          customers.unshift(wc);
        }
        $('#invCustFilter').value = '';
        populateCustomers('', wc.id);
        toast('Walk-in Customer selected!');
      } catch (err) {
        toast(err.message, 'error');
      }
    });
    $('#quickAddCustBtn').addEventListener('click', () => $('#quickCustBox').classList.toggle('hidden'));
    $('#qcCancelBtn').addEventListener('click', () => $('#quickCustBox').classList.add('hidden'));
    $('#qcSaveBtn').addEventListener('click', async () => {
      const name = $('#qcName').value.trim();
      const phone = $('#qcPhone').value.trim();
      const address = $('#qcAddress').value.trim();
      if (!name || !phone || !address) {
        toast('Name, Phone Number, and Address are required.', 'error');
        return;
      }
      try {
        const res = await Api.post('/customers', { name, phone, address });
        customers.unshift(res.data);
        populateCustomers('', res.data.id);
        $('#qcName').value = '';
        $('#qcPhone').value = '';
        $('#qcAddress').value = '';
        $('#quickCustBox').classList.add('hidden');
        toast('Customer added & selected!');
      } catch (err) {
        toast(err.message, 'error');
      }
    });

    const isGstActive = () => gstRegistered && $('#invTypeSelect').value !== 'non_gst_invoice';

    const buildProdOptions = (filter = '') => {
      const q = filter.trim().toLowerCase();
      const list = products.filter((p) => !q || String(p.name).toLowerCase().includes(q) || String(p.sku || '').toLowerCase().includes(q));
      return `<option value="">-- Custom Item --</option>` + list.map((p) =>
        `<option value="${p.id}" data-name="${esc(p.name)}" data-rate="${p.selling_price}" data-gst="${p.gst_rate}">${esc(p.name)} (₹${p.selling_price} | Stock: ${p.current_stock})</option>`
      ).join('');
    };

    const recalcTotals = () => {
      const gstOn = isGstActive();
      const taxRow = $('#ltTaxRow');
      if (taxRow) taxRow.classList.toggle('hidden', !gstOn);

      let subtotal = 0;
      let totalTax = 0;
      document.querySelectorAll('#invItemsWrap .inv-row-grid').forEach((row) => {
        const qty = Math.max(0, Number(row.querySelector('.inv-qty').value || 0));
        const rate = Math.max(0, Number(row.querySelector('.inv-rate').value || 0));
        const gstInput = row.querySelector('.inv-gst');
        const gstRate = gstOn ? Math.max(0, Number(gstInput?.value || 0)) : 0;
        const lineSub = qty * rate;
        subtotal += lineSub;
        totalTax += (lineSub * gstRate) / 100;
        if (gstInput) gstInput.classList.toggle('hidden', !gstOn);
        row.classList.toggle('non-gst', !gstOn);
      });

      const discType = $('#invDiscType').value;
      const discVal = Math.max(0, Number($('#invDiscVal').value || 0));
      let discAmt = discType === 'percent' ? (subtotal * discVal) / 100 : discVal;
      if (discAmt > subtotal) discAmt = subtotal;

      const grand = Math.max(0, subtotal - discAmt + totalTax);
      const paid = Math.min(grand, Math.max(0, Number($('#invAmountPaid').value || 0)));
      const balance = Math.max(0, grand - paid);

      $('#ltSubtotal').textContent = money(subtotal);
      $('#ltDiscount').textContent = `-${money(discAmt)}`;
      $('#ltTax').textContent = money(totalTax);
      $('#ltGrand').textContent = money(grand);
      $('#ltBalance').textContent = money(balance);
      return { grand };
    };

    const addRow = () => {
      const gstOn = isGstActive();
      const div = document.createElement('div');
      div.className = `inv-row-grid ${gstOn ? '' : 'non-gst'}`;
      div.innerHTML = `
        <select class="inv-prod">${buildProdOptions($('#invProdSearch').value)}</select>
        <input class="inv-name" placeholder="Item name *" required>
        <input class="inv-qty" type="number" step="0.01" min="0.01" value="1" placeholder="Qty" required>
        <input class="inv-rate" type="number" step="0.01" min="0" value="0" placeholder="Rate ₹" required>
        <input class="inv-gst ${gstOn ? '' : 'hidden'}" type="number" step="0.01" min="0" value="${gstOn ? '18' : '0'}" placeholder="GST%">
        <button type="button" class="btn btn-sm btn-danger-outline inv-del-row" title="Remove">&times;</button>
      `;
      div.querySelector('.inv-prod').addEventListener('change', (e) => {
        const opt = e.target.selectedOptions[0];
        if (opt && opt.value) {
          div.querySelector('.inv-name').value = opt.dataset.name;
          div.querySelector('.inv-rate').value = opt.dataset.rate;
          if (div.querySelector('.inv-gst')) div.querySelector('.inv-gst').value = opt.dataset.gst;
        }
        recalcTotals();
      });
      div.querySelectorAll('input').forEach((inp) => inp.addEventListener('input', recalcTotals));
      div.querySelector('.inv-del-row').addEventListener('click', () => {
        if (document.querySelectorAll('#invItemsWrap .inv-row-grid').length > 1) {
          div.remove();
          recalcTotals();
        }
      });
      $('#invItemsWrap').appendChild(div);
      recalcTotals();
    };

    addRow();
    $('#addInvRowBtn').addEventListener('click', addRow);
    $('#invProdSearch').addEventListener('input', (e) => {
      const opts = buildProdOptions(e.target.value);
      document.querySelectorAll('#invItemsWrap .inv-prod').forEach((sel) => {
        const cur = sel.value;
        sel.innerHTML = opts;
        if (cur) sel.value = cur;
      });
    });
    $('#invDiscType').addEventListener('change', recalcTotals);
    $('#invDiscVal').addEventListener('input', recalcTotals);
    $('#invAmountPaid').addEventListener('input', recalcTotals);
    if ($('#invTypeSelect') && $('#invTypeSelect').tagName === 'SELECT') {
      $('#invTypeSelect').addEventListener('change', recalcTotals);
    }

    const syncSplitAmount = () => {
      if ($('#invPayMethod').value === 'split') {
        const cash = Math.max(0, Number($('#invSplitCash').value || 0));
        const upi = Math.max(0, Number($('#invSplitUpi').value || 0));
        $('#invAmountPaid').value = (cash + upi).toFixed(2);
        recalcTotals();
      }
    };
    $('#invPayMethod').addEventListener('change', (e) => {
      const isSplit = e.target.value === 'split';
      $('#splitPayWrap').classList.toggle('hidden', !isSplit);
      $('#invAmountPaid').readOnly = isSplit;
      if (isSplit) syncSplitAmount();
    });
    $('#invSplitCash').addEventListener('input', syncSplitAmount);
    $('#invSplitUpi').addEventListener('input', syncSplitAmount);

    $('#invFullPaidBtn').addEventListener('click', () => {
      const { grand } = recalcTotals();
      if ($('#invPayMethod').value === 'split') {
        $('#invSplitCash').value = grand.toFixed(2);
        $('#invSplitUpi').value = '0.00';
      }
      $('#invAmountPaid').value = grand.toFixed(2);
      recalcTotals();
    });

    $('#createInvForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const custId = Number(fd.get('customer_id'));
      if (!custId) {
        toast('Please select or create a customer first.', 'error');
        return;
      }
      const gstOn = isGstActive();
      const items = [...document.querySelectorAll('#invItemsWrap .inv-row-grid')].map((row) => ({
        product_id: row.querySelector('.inv-prod').value ? Number(row.querySelector('.inv-prod').value) : null,
        item_name: row.querySelector('.inv-name').value.trim(),
        quantity: Number(row.querySelector('.inv-qty').value),
        rate: Number(row.querySelector('.inv-rate').value),
        gst_rate: gstOn ? Number(row.querySelector('.inv-gst').value || 0) : 0,
      }));
      const payMethod = fd.get('payment_method');
      const payload = {
        customer_id: custId,
        invoice_type: gstRegistered ? fd.get('invoice_type') : 'non_gst_invoice',
        is_gst: gstOn,
        invoice_date: fd.get('invoice_date'),
        discount_type: fd.get('discount_type'),
        discount_value: Number(fd.get('discount_value') || 0),
        amount_paid: Number(fd.get('amount_paid') || 0),
        payment_method: payMethod,
        items,
      };
      if (payMethod === 'split') {
        const cashAmt = Math.max(0, Number($('#invSplitCash').value || 0));
        const upiAmt = Math.max(0, Number($('#invSplitUpi').value || 0));
        const splits = [];
        if (cashAmt > 0) splits.push({ method: 'cash', amount: cashAmt });
        if (upiAmt > 0) splits.push({ method: 'upi', amount: upiAmt });
        payload.payment_splits = splits;
        payload.amount_paid = cashAmt + upiAmt;
      }
      try {
        const res = await Api.post('/invoices', payload);
        toast('Bill saved!');
        if (onDone) onDone();

        // Step 10: Post-Save Card
        const saved = res.data;
        const inv = saved.invoice;
        const cust = saved.customer || {};
        openModal(`Bill Saved: ${inv.invoice_number}`, `
          <div class="post-save-card">
            <div class="badge badge-success" style="margin-bottom:8px;">Saved Successfully</div>
            <h3 style="margin:4px 0;">${esc(inv.invoice_number)}</h3>
            <p style="margin:4px 0;color:var(--text-muted);font-size:13px;">Customer: <strong>${esc(cust.name || '')}</strong></p>
            <div class="totals-box" style="margin-top:12px;text-align:left;">
              <div class="totals-row"><span>Grand Total</span><strong>${money(inv.grand_total)}</strong></div>
              <div class="totals-row"><span>Amount Paid</span><span>${money(inv.amount_paid)}</span></div>
              <div class="totals-row"><span>Balance Due</span><strong>${money(inv.balance_due)}</strong></div>
            </div>
            <div class="post-save-actions">
              <button type="button" id="psShareWaBtn" class="btn btn-success">Share on WhatsApp</button>
              <button type="button" id="psDownloadPdfBtn" class="btn btn-primary">Download PDF</button>
              <button type="button" id="psPrintA4Btn" class="btn btn-outline">Print A4</button>
              <button type="button" id="psPrint80Btn" class="btn btn-outline">Print 80mm</button>
              <button type="button" id="psNewBillBtn" class="btn btn-outline">+ New Bill</button>
            </div>
          </div>
        `);
        $('#psShareWaBtn').addEventListener('click', () => shareInvoiceWhatsApp(inv.id, inv.invoice_number, cust.phone, inv.grand_total, inv.balance_due));
        $('#psDownloadPdfBtn').addEventListener('click', () => downloadInvoicePdf(inv.id, inv.invoice_number).catch((err) => toast(err.message, 'error')));
        $('#psPrintA4Btn').addEventListener('click', () => window.__bm.openPrint(inv.id, 'a4'));
        $('#psPrint80Btn').addEventListener('click', () => window.__bm.openPrint(inv.id, 'thermal'));
        $('#psNewBillBtn').addEventListener('click', () => openCreateInvoiceModal(onDone));
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  async function renderCustomers() {
    const main = $('#mainContent');
    main.innerHTML = `
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Customers</h3>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button id="importCustBtn" class="btn btn-outline">Import from Contacts</button>
            <button id="addCustBtn" class="btn btn-primary">+ Add Customer</button>
          </div>
        </div>
        <div class="toolbar"><input id="custSearch" placeholder="Search by name or phone number..."></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>Phone</th><th>Address</th><th>Total Bills</th><th>Total Sales</th><th>Pending Balance</th><th>Actions</th></tr></thead>
            <tbody id="custTbody"><tr><td colspan="7">Loading...</td></tr></tbody>
          </table>
        </div>
      </div>
    `;
    const load = async () => {
      const q = encodeURIComponent($('#custSearch').value.trim());
      const res = await Api.get(`/customers?search=${q}`);
      const list = res.data || [];
      $('#custTbody').innerHTML = list.map((c) => `
        <tr>
          <td><button class="link-btn" onclick="window.__bm.viewCustLedger(${c.id})">${esc(c.name)}</button></td>
          <td>${esc(c.phone || '-')}</td>
          <td>${esc(c.address || '-')}</td>
          <td>${Number(c.total_bills || 0)}</td>
          <td>${money(c.total_sales)}</td>
          <td>${money(c.outstanding_balance)}</td>
          <td>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.viewCustLedger(${c.id})">Profile</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.editCustomer(${c.id})">Edit</button>
            <button class="btn btn-sm btn-danger-outline" onclick="window.__bm.deleteCustomer(${c.id}, '${esc(c.name)}')">Delete</button>
          </td>
        </tr>
      `).join('') || '<tr><td colspan="7">No customers found.</td></tr>';
    };
    $('#custSearch').addEventListener('input', load);
    $('#addCustBtn').addEventListener('click', () => openCustomerModal(null, load));
    $('#importCustBtn').addEventListener('click', () => openImportContactsModal(load));
    await load();
  }

  async function openImportContactsModal(onDone) {
    let existingPhones = new Set();
    try {
      const existingRes = await Api.get('/customers?per_page=500');
      (existingRes.data || []).forEach((c) => {
        const p = normalizePhone(c.phone);
        if (p) existingPhones.add(p);
      });
    } catch {}

    const hasContactPicker = Boolean(navigator.contacts && typeof navigator.contacts.select === 'function');
    let staged = [];

    openModal('Import Customers from Contacts', `
      <div class="auth-form">
        ${hasContactPicker ? `
          <div class="step-section">
            <div class="step-title"><span>Phone Contact Picker</span></div>
            <button type="button" id="pickDeviceContactsBtn" class="btn btn-primary btn-sm">Pick from Phone Contacts</button>
          </div>
        ` : ''}
        <div class="step-section">
          <div class="step-title"><span>CSV / Paste Contacts</span></div>
          <p style="margin:0 0 8px;font-size:12px;color:var(--text-muted);">Paste lines as <code>Name, Phone</code> (or upload a .csv file).</p>
          <input type="file" id="csvContactFile" accept=".csv,.txt" style="margin-bottom:8px;">
          <textarea id="pasteContactsArea" rows="4" placeholder="Aarav Sharma, 9876543210&#10;Priya Patel, 9123456789"></textarea>
          <button type="button" id="parseContactsBtn" class="btn btn-outline btn-sm" style="margin-top:8px;">Parse Contacts</button>
        </div>

        <div id="stagedContactsWrap" class="hidden">
          <div class="card-header" style="margin-bottom:8px;">
            <strong style="font-size:13px;">Preview &amp; Edit Contacts</strong>
            <span id="importSummaryText" style="font-size:12px;color:var(--text-muted);"></span>
          </div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Import</th><th>Name *</th><th>Phone *</th><th>Address</th><th>Status</th><th></th></tr></thead>
              <tbody id="stagedContactsBody"></tbody>
            </table>
          </div>
          <button type="button" id="confirmImportBtn" class="btn btn-primary btn-block" style="margin-top:12px;">Import Selected Contacts</button>
        </div>
      </div>
    `);

    const renderStaged = () => {
      const wrap = $('#stagedContactsWrap');
      if (!staged.length) {
        wrap.classList.add('hidden');
        return;
      }
      wrap.classList.remove('hidden');
      const seenInBatch = new Set();
      let readyCount = 0;
      let dupCount = 0;

      $('#stagedContactsBody').innerHTML = staged.map((row, idx) => {
        const norm = normalizePhone(row.phone);
        const isValid = row.name.trim().length > 0 && /^[0-9]{7,15}$/.test(norm);
        const isDup = isValid && (existingPhones.has(norm) || seenInBatch.has(norm));
        if (isValid && !isDup) {
          seenInBatch.add(norm);
          if (row.selected) readyCount++;
        } else if (isDup) {
          dupCount++;
        }
        const statusBadge = !isValid
          ? '<span class="badge badge-danger">Invalid</span>'
          : (isDup ? '<span class="badge badge-warning">Duplicate</span>' : '<span class="badge badge-success">Ready</span>');
        return `
          <tr data-idx="${idx}">
            <td><input type="checkbox" class="imp-chk" ${row.selected && isValid && !isDup ? 'checked' : ''} ${!isValid || isDup ? 'disabled' : ''} style="width:auto;"></td>
            <td><input class="imp-name" value="${esc(row.name)}"></td>
            <td><input class="imp-phone" value="${esc(row.phone)}"></td>
            <td><input class="imp-addr" value="${esc(row.address || '')}" placeholder="Optional"></td>
            <td>${statusBadge}</td>
            <td><button type="button" class="btn btn-sm btn-danger-outline imp-del">&times;</button></td>
          </tr>
        `;
      }).join('');

      $('#importSummaryText').textContent = `${readyCount} ready, ${dupCount} duplicate(s)`;

      $('#stagedContactsBody').querySelectorAll('tr').forEach((tr) => {
        const idx = Number(tr.dataset.idx);
        tr.querySelector('.imp-chk')?.addEventListener('change', (e) => { staged[idx].selected = e.target.checked; });
        tr.querySelector('.imp-name').addEventListener('change', (e) => { staged[idx].name = e.target.value; renderStaged(); });
        tr.querySelector('.imp-phone').addEventListener('change', (e) => { staged[idx].phone = e.target.value; renderStaged(); });
        tr.querySelector('.imp-addr').addEventListener('input', (e) => { staged[idx].address = e.target.value; });
        tr.querySelector('.imp-del').addEventListener('click', () => { staged.splice(idx, 1); renderStaged(); });
      });
    };

    const appendLines = (text) => {
      const lines = String(text || '').split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
      for (const line of lines) {
        const parts = line.split(/[,\t;]+/).map((p) => p.trim());
        if (parts.length >= 2) {
          if (parts[0].toLowerCase() === 'name' && parts[1].toLowerCase().includes('phone')) continue;
          staged.push({ name: parts[0], phone: parts[1], address: parts[2] || '', selected: true });
        }
      }
      renderStaged();
    };

    if (hasContactPicker) {
      $('#pickDeviceContactsBtn').addEventListener('click', async () => {
        try {
          const picked = await navigator.contacts.select(['name', 'tel'], { multiple: true });
          for (const c of picked || []) {
            const name = Array.isArray(c.name) ? (c.name[0] || '') : (c.name || '');
            const tel = Array.isArray(c.tel) ? (c.tel[0] || '') : (c.tel || '');
            if (name || tel) {
              staged.push({ name: String(name).trim(), phone: String(tel).trim(), address: '', selected: true });
            }
          }
          renderStaged();
        } catch (err) {
          toast(err.message || 'Contact picker cancelled.', 'error');
        }
      });
    }

    $('#csvContactFile').addEventListener('change', async (e) => {
      const file = e.target.files?.[0];
      if (!file) return;
      const text = await file.text();
      $('#pasteContactsArea').value = text;
      appendLines(text);
    });

    $('#parseContactsBtn').addEventListener('click', () => {
      appendLines($('#pasteContactsArea').value);
    });

    $('#confirmImportBtn').addEventListener('click', async () => {
      const seen = new Set();
      const contacts = [];
      for (const row of staged) {
        const norm = normalizePhone(row.phone);
        if (row.selected && row.name.trim() && /^[0-9]{7,15}$/.test(norm) && !existingPhones.has(norm) && !seen.has(norm)) {
          seen.add(norm);
          contacts.push({ name: row.name.trim(), phone: norm, address: (row.address || '').trim() });
        }
      }
      if (!contacts.length) {
        toast('No valid non-duplicate contacts selected.', 'error');
        return;
      }
      try {
        const res = await Api.post('/customers/import', { contacts });
        const d = res.data;
        closeModal();
        toast(`Imported ${d.imported_count} customer(s).${d.duplicate_count ? ` Skipped ${d.duplicate_count} duplicate(s).` : ''}`);
        if (onDone) onDone();
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  async function renderProducts() {
    const main = $('#mainContent');
    main.innerHTML = `
      <div class="card">
        <div class="card-header"><h3 class="card-title">Products &amp; Services</h3><button id="addProdBtn" class="btn btn-primary">+ Add Product / Service</button></div>
        <div class="toolbar">
          <input id="prodSearch" placeholder="Search name, SKU, barcode, HSN, IMEI...">
          <label style="flex-direction:row;align-items:center;gap:6px;"><input type="checkbox" id="lowStockOnly" style="width:auto;"> Low Stock Only</label>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>SKU / HSN / IMEI</th><th>Purchase</th><th>Selling</th><th>GST%</th><th>Stock</th><th>Action</th></tr></thead>
            <tbody id="prodTbody"><tr><td colspan="7">Loading...</td></tr></tbody>
          </table>
        </div>
      </div>
    `;
    const load = async () => {
      const q = encodeURIComponent($('#prodSearch').value.trim());
      const low = $('#lowStockOnly').checked ? '1' : '0';
      const res = await Api.get(`/products?search=${q}&low_stock=${low}`);
      $('#prodTbody').innerHTML = (res.data || []).map((p) => {
        const isService = p.item_type === 'service';
        const metaParts = [];
        if (p.sku) metaParts.push(`SKU: ${esc(p.sku)}`);
        if (p.hsn_sac) metaParts.push(`HSN/SAC: ${esc(p.hsn_sac)}`);
        if (p.imei_serial) metaParts.push(`IMEI: ${esc(p.imei_serial)}`);
        if (p.barcode) metaParts.push(`Barcode: ${esc(p.barcode)}`);
        return `
        <tr>
          <td>
            <strong>${esc(p.name)}</strong>
            ${isService ? '<span class="badge badge-neutral" style="margin-left:6px;">Service</span>' : ''}
          </td>
          <td>${metaParts.length ? `<span style="font-size:12px;color:var(--text-muted);">${metaParts.join(' | ')}</span>` : '-'}</td>
          <td>${money(p.purchase_price)}</td>
          <td>${money(p.selling_price)}</td>
          <td>${esc(p.gst_rate)}%</td>
          <td>${isService
            ? '<span class="badge badge-neutral">Service</span>'
            : `<span class="badge ${Number(p.current_stock) <= Number(p.low_stock_threshold) ? 'badge-danger' : 'badge-success'}">${esc(p.current_stock)} ${esc(p.unit)}</span>`}</td>
          <td>${isService
            ? '<span style="color:var(--text-muted);font-size:12px;">-</span>'
            : `<button class="btn btn-sm btn-outline" onclick="window.__bm.adjustStock(${p.id}, '${esc(p.name)}')">Adjust Stock</button>`}</td>
        </tr>
      `;
      }).join('') || '<tr><td colspan="7">No products or services found.</td></tr>';
    };
    $('#prodSearch').addEventListener('input', load);
    $('#lowStockOnly').addEventListener('change', load);
    $('#addProdBtn').addEventListener('click', () => {
      openModal('Add Product / Service', `
        <form id="addProdForm" class="auth-form">
          <div class="form-grid">
            <label>Item Type *
              <select name="item_type" id="prodItemType">
                <option value="product">Product</option>
                <option value="service">Service</option>
              </select>
            </label>
            <label>Name *<input name="name" required></label>
            <label>HSN / SAC<input name="hsn_sac" placeholder="e.g. 8517 or 9983"></label>
            <label>SKU<input name="sku"></label>
            <label>Barcode<input name="barcode"></label>
            <label>IMEI / Serial No.<input name="imei_serial" placeholder="Optional"></label>
            <label>Unit<input name="unit" id="prodUnitInput" value="PCS"></label>
            <label>Purchase Price<input name="purchase_price" type="number" step="0.01" value="0"></label>
            <label>Selling Price *<input name="selling_price" type="number" step="0.01" required></label>
            <label>GST Rate (%)<input name="gst_rate" type="number" step="0.01" value="18"></label>
            <label id="prodOpeningStockWrap">Opening Stock<input name="opening_stock" id="prodOpeningStock" type="number" step="0.01" value="0"></label>
            <label id="prodLowStockWrap">Low Stock Alert<input name="low_stock_threshold" id="prodLowStock" type="number" step="0.01" value="5"></label>
          </div>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
      `);
      const syncItemType = () => {
        const isSvc = $('#prodItemType').value === 'service';
        $('#prodOpeningStockWrap').classList.toggle('hidden', isSvc);
        $('#prodLowStockWrap').classList.toggle('hidden', isSvc);
        $('#prodOpeningStock').disabled = isSvc;
        $('#prodLowStock').disabled = isSvc;
        if (isSvc && $('#prodUnitInput').value === 'PCS') {
          $('#prodUnitInput').value = 'SRV';
        } else if (!isSvc && $('#prodUnitInput').value === 'SRV') {
          $('#prodUnitInput').value = 'PCS';
        }
      };
      $('#prodItemType').addEventListener('change', syncItemType);
      syncItemType();

      $('#addProdForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(e.target));
        if (payload.item_type === 'service') {
          payload.opening_stock = 0;
          payload.low_stock_threshold = 0;
        }
        try {
          await Api.post('/products', payload);
          closeModal();
          toast(payload.item_type === 'service' ? 'Service added!' : 'Product added!');
          load();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
    await load();
  }

  async function renderPurchases() {
    const main = $('#mainContent');
    const [supRes, purRes] = await Promise.all([Api.get('/suppliers'), Api.get('/purchases')]);
    main.innerHTML = `
      <div class="grid-2">
        <div class="card">
          <div class="card-header"><h3 class="card-title">Suppliers</h3><button id="addSupBtn" class="btn btn-sm btn-primary">+ Add Supplier</button></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>Phone</th><th>Total Purchases</th><th>Payable</th></tr></thead>
            <tbody>${(supRes.data || []).map((s) => `<tr><td>${esc(s.name)}</td><td>${esc(s.phone || '-')}</td><td>${money(s.total_purchases)}</td><td>${money(s.outstanding_payable)}</td></tr>`).join('') || '<tr><td colspan="4">No suppliers yet.</td></tr>'}</tbody>
          </table></div>
        </div>
        <div class="card">
          <div class="card-header"><h3 class="card-title">Purchases</h3><button id="addPurBtn" class="btn btn-sm btn-primary">+ Record Purchase</button></div>
          <div class="table-wrap"><table>
            <thead><tr><th>Number</th><th>Supplier</th><th>Date</th><th>Total</th><th>Status</th></tr></thead>
            <tbody>${(purRes.data || []).map((p) => `<tr><td>${esc(p.purchase_number)}</td><td>${esc(p.supplier_name)}</td><td>${esc(p.purchase_date)}</td><td>${money(p.grand_total)}</td><td>${esc(p.payment_status)}</td></tr>`).join('') || '<tr><td colspan="5">No purchases yet.</td></tr>'}</tbody>
          </table></div>
        </div>
      </div>
    `;
    $('#addSupBtn').addEventListener('click', () => {
      openModal('Add Supplier', `
        <form id="supForm" class="auth-form">
          <label>Supplier Name *<input name="name" required></label>
          <label>Phone<input name="phone"></label>
          <label>GSTIN<input name="gstin"></label>
          <button type="submit" class="btn btn-primary">Save Supplier</button>
        </form>
      `);
      $('#supForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try { await Api.post('/suppliers', Object.fromEntries(new FormData(e.target))); closeModal(); renderPurchases(); }
        catch (err) { toast(err.message, 'error'); }
      });
    });
    $('#addPurBtn').addEventListener('click', async () => {
      const sups = supRes.data || [];
      if (!sups.length) { toast('Add a supplier first.', 'error'); return; }
      const prods = (await Api.get('/products?per_page=100')).data || [];
      openModal('Record Purchase', `
        <form id="purForm" class="auth-form">
          <div class="form-grid">
            <label>Supplier *<select name="supplier_id">${sups.map((s) => `<option value="${s.id}">${esc(s.name)}</option>`).join('')}</select></label>
            <label>Type<select name="purchase_type"><option value="purchase_invoice">Purchase Invoice</option><option value="purchase_return">Purchase Return</option></select></label>
            <label>Date *<input type="date" name="purchase_date" value="${new Date().toISOString().slice(0, 10)}" required></label>
          </div>
          <div class="form-grid">
            <label>Product<select name="product_id"><option value="">Custom</option>${prods.map((p) => `<option value="${p.id}">${esc(p.name)}</option>`).join('')}</select></label>
            <label>Item Name *<input name="item_name" required></label>
            <label>Qty *<input name="quantity" type="number" step="0.01" value="1" required></label>
            <label>Rate *<input name="rate" type="number" step="0.01" required></label>
            <label>GST %<input name="gst_rate" type="number" step="0.01" value="18"></label>
          </div>
          <button type="submit" class="btn btn-primary">Save Purchase</button>
        </form>
      `);
      $('#purForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        try {
          await Api.post('/purchases', {
            supplier_id: Number(fd.get('supplier_id')),
            purchase_type: fd.get('purchase_type'),
            purchase_date: fd.get('purchase_date'),
            items: [{
              product_id: fd.get('product_id') ? Number(fd.get('product_id')) : null,
              item_name: fd.get('item_name'),
              quantity: Number(fd.get('quantity')),
              rate: Number(fd.get('rate')),
              gst_rate: Number(fd.get('gst_rate')),
            }],
          });
          closeModal(); toast('Purchase saved!'); renderPurchases();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  async function renderExpenses() {
    const main = $('#mainContent');
    const res = await Api.get('/expenses');
    main.innerHTML = `
      <div class="card">
        <div class="card-header"><h3 class="card-title">Expenses</h3><button id="addExpBtn" class="btn btn-primary">+ Add Expense</button></div>
        <div class="table-wrap"><table>
          <thead><tr><th>Title</th><th>Date</th><th>Method</th><th>Amount</th></tr></thead>
          <tbody>${(res.data || []).map((e) => `<tr><td>${esc(e.title)}</td><td>${esc(e.expense_date)}</td><td>${esc(e.payment_method)}</td><td>${money(e.amount)}</td></tr>`).join('') || '<tr><td colspan="4">No expenses yet.</td></tr>'}</tbody>
        </table></div>
      </div>
    `;
    $('#addExpBtn').addEventListener('click', () => {
      openModal('Add Expense', `
        <form id="expForm" class="auth-form">
          <label>Title *<input name="title" required placeholder="Office Rent"></label>
          <label>Amount *<input name="amount" type="number" step="0.01" required></label>
          <label>Date *<input name="expense_date" type="date" value="${new Date().toISOString().slice(0, 10)}" required></label>
          <label>Payment Method<select name="payment_method"><option value="cash">Cash</option><option value="upi">UPI</option><option value="bank_transfer">Bank Transfer</option><option value="card">Card</option></select></label>
          <button type="submit" class="btn btn-primary">Save Expense</button>
        </form>
      `);
      $('#expForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try { await Api.post('/expenses', Object.fromEntries(new FormData(e.target))); closeModal(); toast('Expense saved!'); renderExpenses(); }
        catch (err) { toast(err.message, 'error'); }
      });
    });
  }

  async function renderPayments() {
    const res = await Api.get('/payments');
    $('#mainContent').innerHTML = `
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Payment History</h3>
          <button id="addPaymentBtn" class="btn btn-primary">+ Record Payment / Advance</button>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>Date</th><th>Direction</th><th>Party</th><th>Method</th><th>Amount</th><th>Ref #</th><th>Actions</th></tr></thead>
          <tbody>${(res.data || []).map((p) => `
            <tr>
              <td>${esc(p.payment_date)}</td>
              <td><span class="badge badge-${p.payment_direction === 'in' ? 'success' : 'warning'}">${esc(p.payment_direction === 'in' ? 'Received' : 'Paid Out')}</span></td>
              <td>${esc(p.party_name || `${p.party_type} #${p.party_id}`)}</td>
              <td>${esc(p.payment_method)}</td>
              <td><strong>${money(p.amount)}</strong></td>
              <td>${esc(p.reference_number || '-')}</td>
              <td><button class="btn btn-sm btn-outline" onclick="window.__bm.openReceipt(${p.id})">Receipt</button></td>
            </tr>
          `).join('') || '<tr><td colspan="7">No payments recorded.</td></tr>'}</tbody>
        </table></div>
      </div>
    `;
    $('#addPaymentBtn').addEventListener('click', async () => {
      try {
        const [custRes, invRes] = await Promise.all([
          Api.get('/customers?per_page=200'),
          Api.get('/invoices?per_page=200'),
        ]);
        const customers = custRes.data || [];
        if (!customers.length) {
          toast('Please add a customer first.', 'error');
          return;
        }
        const pendingInvoices = (invRes.data || []).filter((i) => Number(i.balance_due) > 0);
        openModal('Record Payment / Advance', `
          <form id="advPayForm" class="auth-form">
            <label>Customer *
              <select name="party_id" id="advPayCust" required>
                ${customers.map((c) => `<option value="${c.id}">${esc(c.name)} (${esc(c.phone || 'N/A')})</option>`).join('')}
              </select>
            </label>
            <label>Invoice (Optional — leave blank for Advance)
              <select name="invoice_id" id="advPayInv">
                <option value="">-- Advance / On-Account Payment --</option>
              </select>
            </label>
            <div class="form-grid">
              <label>Amount (₹) *<input name="amount" id="advPayAmt" type="number" step="0.01" min="0.01" required></label>
              <label>Payment Date *<input name="payment_date" type="date" value="${new Date().toISOString().slice(0, 10)}" required></label>
              <label>Payment Method *
                <select name="payment_method" required>
                  <option value="cash">Cash</option>
                  <option value="upi">UPI</option>
                  <option value="bank_transfer">Bank Transfer</option>
                  <option value="card">Card</option>
                  <option value="cheque">Cheque</option>
                  <option value="other">Other</option>
                </select>
              </label>
              <label>Reference / UTR<input name="reference_number" placeholder="Optional"></label>
            </div>
            <label>Notes<input name="notes" placeholder="Optional notes"></label>
            <button type="submit" class="btn btn-primary">Save Payment</button>
          </form>
        `);
        const syncInvoices = () => {
          const cid = Number($('#advPayCust').value);
          const matching = pendingInvoices.filter((i) => Number(i.customer_id) === cid);
          $('#advPayInv').innerHTML = `<option value="">-- Advance / On-Account Payment --</option>` + matching.map((i) =>
            `<option value="${i.id}" data-bal="${Number(i.balance_due)}">${esc(i.invoice_number)} (Due: ${money(i.balance_due)})</option>`
          ).join('');
        };
        $('#advPayCust').addEventListener('change', syncInvoices);
        $('#advPayInv').addEventListener('change', (e) => {
          const opt = e.target.selectedOptions[0];
          if (opt && opt.dataset.bal) {
            $('#advPayAmt').value = Number(opt.dataset.bal).toFixed(2);
          }
        });
        syncInvoices();

        $('#advPayForm').addEventListener('submit', async (e) => {
          e.preventDefault();
          const fd = new FormData(e.target);
          try {
            await Api.post('/payments', {
              payment_direction: 'in',
              party_type: 'customer',
              party_id: Number(fd.get('party_id')),
              invoice_id: fd.get('invoice_id') ? Number(fd.get('invoice_id')) : null,
              amount: Number(fd.get('amount')),
              payment_date: fd.get('payment_date'),
              payment_method: fd.get('payment_method'),
              reference_number: fd.get('reference_number') || null,
              notes: fd.get('notes') || null,
            });
            closeModal();
            toast('Payment recorded!');
            renderPayments();
          } catch (err) { toast(err.message, 'error'); }
        });
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  async function renderReports() {
    const [pnl, gst, out] = await Promise.all([
      Api.get('/reports/profit-loss'),
      Api.get('/reports/gst-summary'),
      Api.get('/reports/outstanding'),
    ]);
    const p = pnl.data;
    const g = gst.data;
    $('#mainContent').innerHTML = `
      <div class="grid-2">
        <div class="card">
          <div class="card-header"><h3 class="card-title">Profit &amp; Loss Statement</h3></div>
          <table>
            <tr><td>Gross Sales</td><td><strong>${money(p.gross_sales)}</strong></td></tr>
            <tr><td>Sales Returns</td><td>${money(p.sales_returns)}</td></tr>
            <tr><td>Tax Collected (GST)</td><td>${money(p.tax_collected)}</td></tr>
            <tr><td>Net Sales (Excl. Tax)</td><td><strong>${money(p.net_sales)}</strong></td></tr>
            <tr><td>Net Purchases</td><td>${money(p.net_purchases)}</td></tr>
            <tr><td>Total Expenses</td><td>${money(p.total_expenses)}</td></tr>
            <tr><td><strong>Actual Net Profit</strong></td><td><strong>${money(p.actual_net_profit)}</strong></td></tr>
          </table>
        </div>
        <div class="card">
          <div class="card-header"><h3 class="card-title">GST Summary</h3></div>
          <table>
            <tr><td>Taxable Sales</td><td>${money(g.output_gst?.taxable_sales)}</td></tr>
            <tr><td>Output CGST</td><td>${money(g.output_gst?.output_cgst)}</td></tr>
            <tr><td>Output SGST</td><td>${money(g.output_gst?.output_sgst)}</td></tr>
            <tr><td>Output IGST</td><td>${money(g.output_gst?.output_igst)}</td></tr>
            <tr><td>Input GST Credit</td><td>${money(g.input_gst_credit)}</td></tr>
            <tr><td><strong>Net GST Payable</strong></td><td><strong>${money(g.net_gst_payable)}</strong></td></tr>
          </table>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Outstanding Receivables (${(out.data?.receivables || []).length})</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>Invoice #</th><th>Customer</th><th>Due Date</th><th>Grand Total</th><th>Balance Due</th></tr></thead>
          <tbody>${(out.data?.receivables || []).map((r) => `<tr><td>${esc(r.invoice_number)}</td><td>${esc(r.customer_name)}</td><td>${esc(r.due_date || '-')}</td><td>${money(r.grand_total)}</td><td>${money(r.balance_due)}</td></tr>`).join('') || '<tr><td colspan="5">No pending receivables.</td></tr>'}</tbody>
        </table></div>
      </div>
    `;
  }

  async function renderSettings() {
    const bizId = Api.getBusinessId();
    const res = await Api.get(`/businesses/${bizId}`);
    const b = res.data;
    const isGst = Number(b.gst_registered) === 1;
    $('#mainContent').innerHTML = `
      <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3 class="card-title">Business Logo</h3></div>
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:12px;">
          ${b.logo_path
            ? `<img src="${esc(b.logo_path)}" alt="Business Logo" style="max-height:68px;max-width:160px;border-radius:8px;border:1px solid var(--border);object-fit:contain;background:#fff;padding:4px;">`
            : '<span style="font-size:13px;color:var(--text-muted);">No logo uploaded yet.</span>'}
        </div>
        <form id="bizLogoForm" class="auth-form" style="flex-direction:row;align-items:flex-end;flex-wrap:wrap;gap:12px;">
          <label style="flex:1;min-width:220px;">Upload Logo (PNG, JPEG, or WebP, max 2MB)
            <input type="file" name="logo" id="bizLogoInput" accept="image/png,image/jpeg,image/webp" required>
          </label>
          <button type="submit" class="btn btn-outline">Upload Logo</button>
        </form>
      </div>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Business Settings</h3></div>
        <form id="bizSettingsForm" class="auth-form">
          <div class="form-grid">
            <label>Business Name *<input name="name" value="${esc(b.name)}" required></label>
            <label>State<input name="state" value="${esc(b.state || '')}"></label>
            <label>GST Registered *
              <select name="gst_registered" id="settingsBizGstReg">
                <option value="0" ${!isGst ? 'selected' : ''}>NO (Non-GST)</option>
                <option value="1" ${isGst ? 'selected' : ''}>YES (GST Registered)</option>
              </select>
            </label>
            <label id="settingsBizGstinWrap" class="${isGst ? '' : 'hidden'}">GSTIN *<input name="gstin" id="settingsBizGstin" value="${esc(b.gstin || '')}" placeholder="27AAPFU0939F1ZV"></label>
            <label>Phone<input name="phone" value="${esc(b.phone || '')}"></label>
            <label>Email<input name="email" type="email" value="${esc(b.email || '')}"></label>
            <label>Invoice Prefix<input name="invoice_prefix" value="${esc(b.invoice_prefix || 'BM')}" maxlength="20"></label>
            <label>Starting Invoice Number<input name="starting_invoice_number" type="number" min="1" value="${Number(b.starting_invoice_number || 1)}"></label>
          </div>
          <label>Address<textarea name="address" rows="2">${esc(b.address || '')}</textarea></label>
          <label>Invoice Terms<textarea name="invoice_terms" rows="2">${esc(b.invoice_terms || '')}</textarea></label>
          <button type="submit" class="btn btn-primary" style="max-width:220px;">Save Settings</button>
        </form>
      </div>
    `;
    bindGstToggle($('#settingsBizGstReg'), $('#settingsBizGstinWrap'), $('#settingsBizGstin'));
    $('#bizLogoForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const file = $('#bizLogoInput').files?.[0];
      if (!file) {
        toast('Please select a logo image.', 'error');
        return;
      }
      const fd = new FormData();
      fd.append('logo', file);
      try {
        await Api.post(`/businesses/${bizId}/logo`, fd);
        toast('Business logo updated!');
        await renderSettings();
      } catch (err) { toast(err.message, 'error'); }
    });
    $('#bizSettingsForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const body = Object.fromEntries(new FormData(e.target));
        body.gst_registered = Number(body.gst_registered) === 1 ? 1 : 0;
        body.starting_invoice_number = Math.max(1, Number(body.starting_invoice_number || 1));
        body.invoice_prefix = (body.invoice_prefix || 'BM').trim() || 'BM';
        if (!body.gst_registered) body.gstin = '';
        await Api.put(`/businesses/${bizId}`, body);
        toast('Settings updated!');
        await loadSession();
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  async function renderAdmin() {
    const [stats, subs, users, adsRes] = await Promise.all([
      Api.get('/admin/stats', false),
      Api.get('/admin/subscriptions', false),
      Api.get('/admin/users', false),
      Api.get('/admin/ads', false),
    ]);
    const st = stats.data;
    const adCfg = adsRes.data?.settings || {};
    const adMetrics = adsRes.data?.metrics || [];

    $('#mainContent').innerHTML = `
      <div class="grid-4">
        <div class="card"><div class="kpi-label">Total Users</div><div class="kpi-value">${st.total_users}</div></div>
        <div class="card"><div class="kpi-label">Total Businesses</div><div class="kpi-value">${st.total_businesses}</div></div>
        <div class="card"><div class="kpi-label">Active Subscriptions</div><div class="kpi-value">${st.active_subscriptions}</div></div>
        <div class="card"><div class="kpi-label">Pending Verifications</div><div class="kpi-value">${st.pending_subscriptions}</div></div>
      </div>

      <div class="card" style="margin-bottom:16px;">
        <div class="card-header">
          <h3 class="card-title">Advertisement Controls</h3>
          <a href="/privacy.html" target="_blank" class="btn btn-sm btn-outline" style="text-decoration:none;">View Public Privacy &amp; Ad Page</a>
        </div>
        <form id="adminAdsForm" class="auth-form">
          <div class="form-grid">
            <label class="checkbox-row"><input type="checkbox" name="ads_enabled" ${Number(adCfg.ads_enabled) === 1 ? 'checked' : ''}> Enable Ads Globally (Android AdMob)</label>
            <label class="checkbox-row"><input type="checkbox" name="adsense_enabled" ${Number(adCfg.adsense_enabled) === 1 ? 'checked' : ''}> Enable Public AdSense</label>
            <label class="checkbox-row"><input type="checkbox" name="consent_required" ${Number(adCfg.consent_required) === 1 ? 'checked' : ''}> Require Ad Consent</label>
          </div>
          <div class="form-grid">
            <label>AdSense Client ID<input name="adsense_client_id" value="${esc(adCfg.adsense_client_id || '')}" placeholder="ca-pub-xxxxxxxxxxxxxxxx"></label>
            <label>Android AdMob App ID<input name="android_app_id" value="${esc(adCfg.android_app_id || '')}" placeholder="ca-app-pub-xxxx~yyyy"></label>
            <label>Dashboard Banner Unit ID<input name="android_banner_dashboard" value="${esc(adCfg.android_banner_dashboard || '')}"></label>
            <label>Items Banner Unit ID<input name="android_banner_items" value="${esc(adCfg.android_banner_items || '')}"></label>
            <label>Customers Banner Unit ID<input name="android_banner_customers" value="${esc(adCfg.android_banner_customers || '')}"></label>
            <label>Reports Banner Unit ID<input name="android_banner_reports" value="${esc(adCfg.android_banner_reports || '')}"></label>
          </div>
          <div class="form-grid">
            <label class="checkbox-row"><input type="checkbox" name="placement_dashboard" ${Number(adCfg.placement_dashboard) === 1 ? 'checked' : ''}> Placement: Dashboard</label>
            <label class="checkbox-row"><input type="checkbox" name="placement_items" ${Number(adCfg.placement_items) === 1 ? 'checked' : ''}> Placement: Items</label>
            <label class="checkbox-row"><input type="checkbox" name="placement_customers" ${Number(adCfg.placement_customers) === 1 ? 'checked' : ''}> Placement: Customers</label>
            <label class="checkbox-row"><input type="checkbox" name="placement_reports" ${Number(adCfg.placement_reports) === 1 ? 'checked' : ''}> Placement: Reports</label>
          </div>
          <button type="submit" class="btn btn-primary" style="max-width:220px;">Save Ad Settings</button>
        </form>
        <div class="table-wrap" style="margin-top:16px;">
          <table>
            <thead><tr><th>Platform</th><th>Placement</th><th>Event Type</th><th>Total</th></tr></thead>
            <tbody>${adMetrics.map((m) => `
              <tr>
                <td>${esc(m.platform)}</td>
                <td>${esc(m.placement)}</td>
                <td>${esc(m.event_type)}</td>
                <td><strong>${Number(m.total || 0)}</strong></td>
              </tr>
            `).join('') || '<tr><td colspan="4">No ad metrics recorded yet.</td></tr>'}</tbody>
          </table>
        </div>
      </div>

      <div class="card" style="margin-bottom:16px;">
        <div class="card-header"><h3 class="card-title">Subscription Verification Queue</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>User</th><th>Plan</th><th>Amount</th><th>Ref #</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>${(subs.data || []).map((s) => `
            <tr>
              <td>${esc(s.user_name)} (${esc(s.user_email)})</td>
              <td>${esc(s.plan_name)} (${esc(s.billing_cycle)})</td>
              <td>${money(s.amount_paid)}</td>
              <td>${esc(s.payment_reference || '-')}</td>
              <td>${esc(s.status)}</td>
              <td>${s.status === 'pending' ? `<button class="btn btn-sm btn-primary" onclick="window.__bm.verifySub(${s.id}, 'approve')">Approve</button> <button class="btn btn-sm btn-danger-outline" onclick="window.__bm.verifySub(${s.id}, 'reject')">Reject</button>` : '-'}</td>
            </tr>
          `).join('')}</tbody>
        </table></div>
      </div>
      <div class="card">
        <div class="card-header"><h3 class="card-title">Registered Users</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>${(users.data || []).map((u) => `
            <tr>
              <td>${esc(u.name)}</td>
              <td>${esc(u.email)}</td>
              <td>${esc(u.system_role)}</td>
              <td>${u.is_suspended ? '<span class="badge badge-danger">Suspended</span>' : '<span class="badge badge-success">Active</span>'}</td>
              <td>${u.system_role !== 'super_admin' ? `<button class="btn btn-sm btn-outline" onclick="window.__bm.toggleSuspend(${u.id}, ${u.is_suspended ? 'false' : 'true'})">${u.is_suspended ? 'Activate' : 'Suspend'}</button>` : '-'}</td>
            </tr>
          `).join('')}</tbody>
        </table></div>
      </div>
    `;

    $('#adminAdsForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const form = e.target;
      const body = {
        ads_enabled: form.ads_enabled.checked,
        adsense_enabled: form.adsense_enabled.checked,
        consent_required: form.consent_required.checked,
        adsense_client_id: form.adsense_client_id.value.trim(),
        android_app_id: form.android_app_id.value.trim(),
        android_banner_dashboard: form.android_banner_dashboard.value.trim(),
        android_banner_items: form.android_banner_items.value.trim(),
        android_banner_customers: form.android_banner_customers.value.trim(),
        android_banner_reports: form.android_banner_reports.value.trim(),
        placement_dashboard: form.placement_dashboard.checked,
        placement_items: form.placement_items.checked,
        placement_customers: form.placement_customers.checked,
        placement_reports: form.placement_reports.checked,
      };
      try {
        await Api.put('/admin/ads', body, false);
        toast('Advertisement settings saved!');
        renderAdmin();
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  window.__bm = {
    openPdf: async (id) => {
      try {
        const blob = await Api.fetchBlob(`/invoices/${id}/pdf`);
        window.open(URL.createObjectURL(blob), '_blank');
      } catch (err) { toast(err.message, 'error'); }
    },
    downloadPdf: async (id, invNum) => {
      try {
        await downloadInvoicePdf(id, invNum);
        toast('PDF downloaded!');
      } catch (err) { toast(err.message, 'error'); }
    },
    openPrint: async (id, mode) => {
      try {
        const blob = await Api.fetchBlob(`/invoices/${id}/print?mode=${mode}`);
        window.open(URL.createObjectURL(blob), '_blank');
      } catch (err) { toast(err.message, 'error'); }
    },
    shareWhatsApp: (id, invNum, phone, grandTotal, balanceDue) => shareInvoiceWhatsApp(id, invNum, phone, grandTotal, balanceDue),
    viewInvoice: async (id) => {
      try {
        const res = await Api.get(`/invoices/${id}`);
        const { invoice: inv, customer: cust, items } = res.data;
        openModal(`Invoice: ${inv.invoice_number}`, `
          <div style="margin-bottom:12px;">
            <div><strong>Customer:</strong> ${esc(cust.name || '-')} (${esc(cust.phone || '-')})</div>
            <div style="font-size:12px;color:var(--text-muted);">${esc(cust.address || '')}</div>
            <div style="font-size:12px;color:var(--text-muted);margin-top:4px;">Date: ${esc(inv.invoice_date)} | Type: ${esc(inv.invoice_type)} | Status: <strong>${esc(inv.payment_status)}</strong></div>
          </div>
          <div class="table-wrap" style="margin-bottom:12px;">
            <table>
              <thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th>GST</th><th>Total</th></tr></thead>
              <tbody>${(items || []).map((it) => `
                <tr>
                  <td>${esc(it.item_name)}</td>
                  <td>${Number(it.quantity)}</td>
                  <td>${money(it.rate)}</td>
                  <td>${Number(it.gst_rate)}%</td>
                  <td>${money(it.line_total)}</td>
                </tr>
              `).join('')}</tbody>
            </table>
          </div>
          <div class="totals-box" style="margin-bottom:12px;">
            <div class="totals-row"><span>Subtotal</span><span>${money(inv.subtotal)}</span></div>
            <div class="totals-row"><span>Discount</span><span>-${money(inv.discount_amount)}</span></div>
            <div class="totals-row"><span>Tax</span><span>${money(inv.total_tax)}</span></div>
            <div class="totals-row grand"><span>Grand Total</span><span>${money(inv.grand_total)}</span></div>
            <div class="totals-row"><span>Paid</span><span>${money(inv.amount_paid)}</span></div>
            <div class="totals-row"><span>Balance Due</span><strong>${money(inv.balance_due)}</strong></div>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-sm btn-primary" onclick="window.__bm.downloadPdf(${inv.id}, '${esc(inv.invoice_number)}')">Download PDF</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${inv.id}, 'a4')">Print A4</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${inv.id}, 'thermal')">Print 80mm</button>
            <button class="btn btn-sm btn-success" onclick="window.__bm.shareWhatsApp(${inv.id}, '${esc(inv.invoice_number)}', '${esc(cust.phone || '')}', ${Number(inv.grand_total || 0)}, ${Number(inv.balance_due || 0)})">Share on WhatsApp</button>
          </div>
        `);
      } catch (err) { toast(err.message, 'error'); }
    },
    editCustomer: async (id) => {
      try {
        const res = await Api.get(`/customers/${id}`);
        openCustomerModal(res.data, () => {
          if (state.currentPage === 'customers') renderCustomers();
        });
      } catch (err) { toast(err.message, 'error'); }
    },
    deleteCustomer: async (id, name) => {
      if (!confirm(`Delete customer "${name}"?`)) return;
      try {
        await Api.del(`/customers/${id}`);
        toast('Customer deleted.');
        if (state.currentPage === 'customers') renderCustomers();
      } catch (err) { toast(err.message, 'error'); }
    },
    recordPayment: (invoiceId, customerId, invoiceNumber, balanceDue, onDone = null) => {
      openModal(`Record Payment: ${invoiceNumber}`, `
        <form id="recPayForm" class="auth-form">
          <label>Amount (₹) *<input name="amount" type="number" step="0.01" min="0.01" max="${Number(balanceDue)}" value="${Number(balanceDue).toFixed(2)}" required></label>
          <label>Payment Date *<input name="payment_date" type="date" value="${new Date().toISOString().slice(0, 10)}" required></label>
          <label>Payment Method *
            <select name="payment_method" required>
              <option value="cash">Cash</option>
              <option value="upi">UPI</option>
              <option value="bank_transfer">Bank Transfer</option>
              <option value="card">Card</option>
              <option value="cheque">Cheque</option>
            </select>
          </label>
          <label>Reference / UTR<input name="reference_number" placeholder="Optional"></label>
          <label>Notes<input name="notes" placeholder="Payment notes"></label>
          <button type="submit" class="btn btn-primary">Save Payment</button>
        </form>
      `);
      $('#recPayForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        try {
          await Api.post('/payments', {
            payment_direction: 'in',
            party_type: 'customer',
            party_id: customerId,
            invoice_id: invoiceId,
            amount: Number(fd.get('amount')),
            payment_date: fd.get('payment_date'),
            payment_method: fd.get('payment_method'),
            reference_number: fd.get('reference_number') || null,
            notes: fd.get('notes') || null,
          });
          closeModal();
          toast('Payment recorded!');
          if (onDone) onDone();
          else if (state.currentPage === 'invoices') renderInvoices();
          else if (state.currentPage === 'customers') renderCustomers();
        } catch (err) { toast(err.message, 'error'); }
      });
    },
    openReceipt: async (paymentId) => {
      try {
        const blob = await Api.fetchBlob(`/payments/${paymentId}/receipt`);
        window.open(URL.createObjectURL(blob), '_blank');
      } catch (err) { toast(err.message, 'error'); }
    },
    viewCustLedger: async (id, from = '', to = '') => {
      try {
        const params = new URLSearchParams();
        if (from) params.set('from', from);
        if (to) params.set('to', to);
        const qs = params.toString() ? `?${params.toString()}` : '';
        const res = await Api.get(`/customers/${id}/ledger${qs}`);
        const d = res.data;
        const c = d.customer;
        const s = d.summary;
        const pending = s.pending_balance ?? s.outstanding_balance;
        const opening = s.opening_balance ?? s.previous_balance ?? 0;
        const txns = d.transactions || [];
        openModal(`Customer Profile: ${c.name}`, `
          <div class="step-section" style="margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">
              <div>
                <h3 style="margin:0 0 4px;">${esc(c.name)}</h3>
                <div style="font-size:13px;color:var(--text-muted);">Phone: <strong>${esc(c.phone || '-')}</strong></div>
                <div style="font-size:13px;color:var(--text-muted);">Address: ${esc(c.address || '-')}</div>
              </div>
              <button type="button" class="btn btn-sm btn-outline" onclick="window.__bm.editCustomer(${c.id})">Edit Details</button>
            </div>
          </div>
          <div class="toolbar" style="margin-bottom:14px;">
            <label style="flex:1;min-width:130px;">From Date<input type="date" id="ledgerFromDate" value="${esc(from)}"></label>
            <label style="flex:1;min-width:130px;">To Date<input type="date" id="ledgerToDate" value="${esc(to)}"></label>
            <button type="button" id="ledgerFilterBtn" class="btn btn-sm btn-primary" style="align-self:flex-end;">Filter</button>
            <button type="button" id="ledgerClearBtn" class="btn btn-sm btn-outline" style="align-self:flex-end;">Clear</button>
          </div>
          <div class="grid-4" style="grid-template-columns:repeat(auto-fit,minmax(125px,1fr));margin-bottom:14px;">
            <div class="card" style="padding:12px;"><div class="kpi-label">Previous Balance</div><div class="kpi-value" style="font-size:17px;">${money(opening)}</div></div>
            <div class="card" style="padding:12px;"><div class="kpi-label">Total Bills</div><div class="kpi-value" style="font-size:17px;">${Number(s.total_bills ?? (d.invoices || []).length)}</div></div>
            <div class="card" style="padding:12px;"><div class="kpi-label">Total Sales</div><div class="kpi-value" style="font-size:17px;">${money(s.total_sales)}</div></div>
            <div class="card" style="padding:12px;"><div class="kpi-label">Total Paid</div><div class="kpi-value" style="font-size:17px;">${money(s.total_paid ?? 0)}</div></div>
            <div class="card" style="padding:12px;"><div class="kpi-label">Pending Balance</div><div class="kpi-value" style="font-size:17px;color:${Number(pending) > 0 ? 'var(--danger)' : 'var(--success)'};">${money(pending)}</div></div>
          </div>
          <h4 style="margin:0 0 8px;">Transaction History</h4>
          <div class="table-wrap" style="margin-bottom:16px;"><table>
            <thead><tr><th>Date</th><th>Type</th><th>Ref #</th><th>Details</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>${txns.map((t) => {
              const isPay = t.kind === 'payment';
              return `
                <tr>
                  <td>${esc(t.date)}</td>
                  <td><span class="badge badge-${isPay ? 'success' : 'neutral'}">${isPay ? 'Payment' : 'Invoice'}</span></td>
                  <td><strong>${esc(t.number)}</strong></td>
                  <td>${isPay
                    ? `${esc(t.method || '-')}${t.reference_number ? ` (${esc(t.reference_number)})` : ''}`
                    : `Paid: ${money(t.paid)} | Bal: ${money(t.balance)}`}</td>
                  <td><strong>${money(t.amount)}</strong></td>
                  <td><span class="badge badge-${t.status === 'paid' || t.status === 'received' ? 'success' : (t.status === 'partial' ? 'warning' : 'danger')}">${esc(t.status)}</span></td>
                  <td>${isPay
                    ? `<button class="btn btn-sm btn-outline" onclick="window.__bm.openReceipt(${t.id})">Receipt</button>`
                    : `<button class="btn btn-sm btn-outline" onclick="window.__bm.viewInvoice(${t.id})">View</button>`}</td>
                </tr>
              `;
            }).join('') || '<tr><td colspan="7">No transactions in this range.</td></tr>'}</tbody>
          </table></div>
          <h4 style="margin:0 0 8px;">All Bills</h4>
          <div class="table-wrap"><table>
            <thead><tr><th>Invoice #</th><th>Date</th><th>Total</th><th>Paid</th><th>Remaining</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>${(d.invoices || []).map((i) => `
              <tr>
                <td><strong>${esc(i.invoice_number)}</strong></td>
                <td>${esc(i.invoice_date)}</td>
                <td>${money(i.grand_total)}</td>
                <td>${money(i.amount_paid)}</td>
                <td>${money(i.balance_due)}</td>
                <td><span class="badge badge-${i.payment_status === 'paid' ? 'success' : (i.payment_status === 'partial' ? 'warning' : 'danger')}">${esc(i.payment_status)}</span></td>
                <td>
                  <button class="btn btn-sm btn-outline" onclick="window.__bm.viewInvoice(${i.id})">View</button>
                  <button class="btn btn-sm btn-outline" onclick="window.__bm.downloadPdf(${i.id}, '${esc(i.invoice_number)}')">PDF</button>
                  <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'a4')">A4</button>
                  <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'thermal')">80mm</button>
                  <button class="btn btn-sm btn-success" onclick="window.__bm.shareWhatsApp(${i.id}, '${esc(i.invoice_number)}', '${esc(c.phone || '')}', ${Number(i.grand_total || 0)}, ${Number(i.balance_due || 0)})">WhatsApp</button>
                  ${Number(i.balance_due) > 0 ? `<button class="btn btn-sm btn-primary" onclick="window.__bm.recordPayment(${i.id}, ${c.id}, '${esc(i.invoice_number)}', ${Number(i.balance_due)}, () => window.__bm.viewCustLedger(${c.id}))">Record Payment</button>` : ''}
                </td>
              </tr>
            `).join('') || '<tr><td colspan="7">No bills for this customer yet.</td></tr>'}</tbody>
          </table></div>
        `);
        $('#ledgerFilterBtn').addEventListener('click', () => {
          window.__bm.viewCustLedger(id, $('#ledgerFromDate').value, $('#ledgerToDate').value);
        });
        $('#ledgerClearBtn').addEventListener('click', () => {
          window.__bm.viewCustLedger(id, '', '');
        });
      } catch (err) { toast(err.message, 'error'); }
    },
    adjustStock: (id, name) => {
      openModal(`Adjust Stock: ${name}`, `
        <form id="adjForm" class="auth-form">
          <label>Type<select name="type"><option value="adjustment_in">Add Stock (+)</option><option value="adjustment_out">Reduce Stock (-)</option></select></label>
          <label>Quantity *<input name="quantity" type="number" step="0.01" required></label>
          <label>Notes<input name="notes" placeholder="Reason for adjustment"></label>
          <button type="submit" class="btn btn-primary">Apply Adjustment</button>
        </form>
      `);
      $('#adjForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try { await Api.post(`/products/${id}/stock-adjust`, Object.fromEntries(new FormData(e.target))); closeModal(); toast('Stock updated!'); renderProducts(); }
        catch (err) { toast(err.message, 'error'); }
      });
    },
    verifySub: async (id, action) => {
      try { await Api.post(`/admin/subscriptions/${id}/verify`, { action }, false); toast(`Subscription ${action}d`); renderAdmin(); }
      catch (err) { toast(err.message, 'error'); }
    },
    toggleSuspend: async (id, suspend) => {
      try { await Api.patch(`/admin/users/${id}/suspend`, { is_suspended: suspend }, false); toast('User updated'); renderAdmin(); }
      catch (err) { toast(err.message, 'error'); }
    },
  };

  document.addEventListener('DOMContentLoaded', bootstrap);
})();
