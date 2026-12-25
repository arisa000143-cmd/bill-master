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

  async function loadSession() {
    const res = await Api.get('/auth/me', false);
    state.user = res.data.user;
    state.plan = res.data.plan;
    state.businesses = res.data.businesses || [];

    $('#authView').classList.add('hidden');
    $('#appShell').classList.remove('hidden');
    $('#userNameLabel').textContent = state.user.name;
    $('#userPlanLabel').textContent = `${state.plan?.name || 'Free'} Plan`;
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

  function promptCreateBusiness(required = false) {
    openModal('Create New Business', `
      <form id="createBizForm" class="auth-form">
        <div class="form-grid">
          <label>Business Name *<input name="name" required placeholder="Sharma Traders"></label>
          <label>State<input name="state" placeholder="Maharashtra"></label>
          <label>GSTIN (Optional)<input name="gstin" placeholder="27AAPFU0939F1ZV"></label>
          <label>Phone<input name="phone" placeholder="9876543210"></label>
          <label>Email<input name="email" type="email" placeholder="billing@sharmatraders.com"></label>
          <label>Invoice Prefix<input name="invoice_prefix" value="INV"></label>
        </div>
        <label>Address<textarea name="address" rows="2"></textarea></label>
        <button type="submit" class="btn btn-primary">${required ? 'Create Business & Continue' : 'Create Business'}</button>
      </form>
    `);
    $('#createBizForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const body = Object.fromEntries(new FormData(e.target));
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
      subscriptions: 'Subscription Plans',
      settings: 'Business Settings',
      admin: 'Super Admin Panel',
    };
    $('#pageTitle').textContent = titles[page] || 'BILL MASTER';

    if (state.businesses.length === 0 && !['subscriptions', 'admin'].includes(page)) {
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
      subscriptions: renderSubscriptions,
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
      main.innerHTML = `
        <div class="grid-4">
          <div class="card"><div class="kpi-label">Today's Sales</div><div class="kpi-value">${money(d.today_sales)}</div></div>
          <div class="card"><div class="kpi-label">Monthly Sales</div><div class="kpi-value">${money(d.monthly_sales)}</div></div>
          <div class="card"><div class="kpi-label">Pending Payments</div><div class="kpi-value">${money(d.pending_payments)}</div></div>
          <div class="card"><div class="kpi-label">Monthly Est. Profit</div><div class="kpi-value">${money(d.monthly_estimated_profit)}</div></div>
          <div class="card"><div class="kpi-label">Total Invoices</div><div class="kpi-value">${d.total_invoices}</div></div>
          <div class="card"><div class="kpi-label">Total Customers</div><div class="kpi-value">${d.total_customers}</div></div>
          <div class="card"><div class="kpi-label">Total Products</div><div class="kpi-value">${d.total_products}</div></div>
          <div class="card"><div class="kpi-label">Low Stock Alerts</div><div class="kpi-value" style="color:${d.low_stock_count > 0 ? 'var(--danger)' : 'inherit'}">${d.low_stock_count}</div></div>
        </div>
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

  async function renderInvoices() {
    const main = $('#mainContent');
    main.innerHTML = `
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Invoices &amp; Billing</h3>
          <button id="newInvoiceBtn" class="btn btn-primary">+ Create Invoice</button>
        </div>
        <div class="toolbar">
          <input id="invSearch" placeholder="Search invoice # or customer...">
          <select id="invTypeFilter" style="max-width:180px">
            <option value="">All Types</option>
            <option value="gst_invoice">GST Invoice</option>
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
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPdf(${i.id})">PDF</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'a4')">A4</button>
            <button class="btn btn-sm btn-outline" onclick="window.__bm.openPrint(${i.id}, 'thermal')">80mm</button>
          </td>
        </tr>
      `).join('') || '<tr><td colspan="8">No invoices found.</td></tr>';
    };

    $('#invSearch').addEventListener('input', load);
    $('#invTypeFilter').addEventListener('change', load);
    $('#newInvoiceBtn').addEventListener('click', () => openCreateInvoiceModal(load));
    await load();
  }

  async function openCreateInvoiceModal(onDone) {
    const [custRes, prodRes] = await Promise.all([Api.get('/customers?per_page=100'), Api.get('/products?per_page=100')]);
    const customers = custRes.data || [];
    const products = prodRes.data || [];
    if (!customers.length) {
      toast('Please add a customer first.', 'error');
      return;
    }

    openModal('Create Invoice', `
      <form id="createInvForm" class="auth-form">
        <div class="form-grid">
          <label>Customer *
            <select name="customer_id" required>
              ${customers.map((c) => `<option value="${c.id}">${esc(c.name)} (${esc(c.state || 'N/A')})</option>`).join('')}
            </select>
          </label>
          <label>Invoice Type *
            <select name="invoice_type">
              <option value="gst_invoice">GST Invoice</option>
              <option value="non_gst_invoice">Non-GST Invoice</option>
              <option value="estimate">Estimate / Quotation</option>
              <option value="proforma">Proforma Invoice</option>
              <option value="sales_return">Sales Return</option>
              <option value="credit_note">Credit Note</option>
              <option value="debit_note">Debit Note</option>
            </select>
          </label>
          <label>Invoice Date *<input type="date" name="invoice_date" value="${new Date().toISOString().slice(0, 10)}" required></label>
          <label>Due Date<input type="date" name="due_date"></label>
          <label>Amount Paid<input type="number" step="0.01" name="amount_paid" value="0"></label>
        </div>
        <div class="card" style="padding:12px;">
          <div class="card-header"><strong>Line Items</strong><button type="button" id="addInvRowBtn" class="btn btn-sm btn-outline">+ Add Item</button></div>
          <div id="invItemsWrap"></div>
        </div>
        <button type="submit" class="btn btn-primary">Save Invoice</button>
      </form>
    `);

    const addRow = () => {
      const div = document.createElement('div');
      div.className = 'form-grid';
      div.style.marginBottom = '8px';
      div.innerHTML = `
        <select class="inv-prod">
          <option value="">Custom Item</option>
          ${products.map((p) => `<option value="${p.id}" data-name="${esc(p.name)}" data-rate="${p.selling_price}" data-gst="${p.gst_rate}">${esc(p.name)} (Stock: ${p.current_stock})</option>`).join('')}
        </select>
        <input class="inv-name" placeholder="Item name" required>
        <input class="inv-qty" type="number" step="0.01" value="1" placeholder="Qty" required>
        <input class="inv-rate" type="number" step="0.01" value="0" placeholder="Rate" required>
        <input class="inv-gst" type="number" step="0.01" value="18" placeholder="GST%">
      `;
      div.querySelector('.inv-prod').addEventListener('change', (e) => {
        const opt = e.target.selectedOptions[0];
        if (opt.value) {
          div.querySelector('.inv-name').value = opt.dataset.name;
          div.querySelector('.inv-rate').value = opt.dataset.rate;
          div.querySelector('.inv-gst').value = opt.dataset.gst;
        }
      });
      $('#invItemsWrap').appendChild(div);
    };
    addRow();
    $('#addInvRowBtn').addEventListener('click', addRow);

    $('#createInvForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const items = [...document.querySelectorAll('#invItemsWrap > div')].map((row) => ({
        product_id: row.querySelector('.inv-prod').value ? Number(row.querySelector('.inv-prod').value) : null,
        item_name: row.querySelector('.inv-name').value,
        quantity: Number(row.querySelector('.inv-qty').value),
        rate: Number(row.querySelector('.inv-rate').value),
        gst_rate: Number(row.querySelector('.inv-gst').value),
      }));
      try {
        await Api.post('/invoices', {
          customer_id: Number(fd.get('customer_id')),
          invoice_type: fd.get('invoice_type'),
          invoice_date: fd.get('invoice_date'),
          due_date: fd.get('due_date') || null,
          amount_paid: Number(fd.get('amount_paid') || 0),
          items,
        });
        closeModal();
        toast('Invoice created!');
        onDone();
      } catch (err) {
        toast(err.message, 'error');
      }
    });
  }

  async function renderCustomers() {
    const main = $('#mainContent');
    main.innerHTML = `
      <div class="card">
        <div class="card-header"><h3 class="card-title">Customers</h3><button id="addCustBtn" class="btn btn-primary">+ Add Customer</button></div>
        <div class="toolbar"><input id="custSearch" placeholder="Search name, phone, GSTIN..."></div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>Phone</th><th>State</th><th>GSTIN</th><th>Total Sales</th><th>Outstanding</th><th>Ledger</th></tr></thead>
            <tbody id="custTbody"><tr><td colspan="7">Loading...</td></tr></tbody>
          </table>
        </div>
      </div>
    `;
    const load = async () => {
      const q = encodeURIComponent($('#custSearch').value.trim());
      const res = await Api.get(`/customers?search=${q}`);
      $('#custTbody').innerHTML = (res.data || []).map((c) => `
        <tr>
          <td><strong>${esc(c.name)}</strong></td>
          <td>${esc(c.phone || '-')}</td>
          <td>${esc(c.state || '-')}</td>
          <td>${esc(c.gstin || '-')}</td>
          <td>${money(c.total_sales)}</td>
          <td>${money(c.outstanding_balance)}</td>
          <td><button class="btn btn-sm btn-outline" onclick="window.__bm.viewCustLedger(${c.id})">Ledger</button></td>
        </tr>
      `).join('') || '<tr><td colspan="7">No customers found.</td></tr>';
    };
    $('#custSearch').addEventListener('input', load);
    $('#addCustBtn').addEventListener('click', () => {
      openModal('Add Customer', `
        <form id="addCustForm" class="auth-form">
          <div class="form-grid">
            <label>Name *<input name="name" required></label>
            <label>Phone<input name="phone"></label>
            <label>Email<input name="email" type="email"></label>
            <label>State<input name="state"></label>
            <label>GSTIN<input name="gstin"></label>
            <label>Opening Balance<input name="opening_balance" type="number" step="0.01" value="0"></label>
          </div>
          <label>Address<textarea name="address" rows="2"></textarea></label>
          <button type="submit" class="btn btn-primary">Save Customer</button>
        </form>
      `);
      $('#addCustForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await Api.post('/customers', Object.fromEntries(new FormData(e.target)));
          closeModal();
          toast('Customer added!');
          load();
        } catch (err) { toast(err.message, 'error'); }
      });
    });
    await load();
  }

  async function renderProducts() {
    const main = $('#mainContent');
    main.innerHTML = `
      <div class="card">
        <div class="card-header"><h3 class="card-title">Products &amp; Inventory</h3><button id="addProdBtn" class="btn btn-primary">+ Add Product</button></div>
        <div class="toolbar">
          <input id="prodSearch" placeholder="Search name, SKU, barcode...">
          <label style="flex-direction:row;align-items:center;gap:6px;"><input type="checkbox" id="lowStockOnly" style="width:auto;"> Low Stock Only</label>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>SKU</th><th>Purchase</th><th>Selling</th><th>GST%</th><th>Stock</th><th>Action</th></tr></thead>
            <tbody id="prodTbody"><tr><td colspan="7">Loading...</td></tr></tbody>
          </table>
        </div>
      </div>
    `;
    const load = async () => {
      const q = encodeURIComponent($('#prodSearch').value.trim());
      const low = $('#lowStockOnly').checked ? '1' : '0';
      const res = await Api.get(`/products?search=${q}&low_stock=${low}`);
      $('#prodTbody').innerHTML = (res.data || []).map((p) => `
        <tr>
          <td><strong>${esc(p.name)}</strong></td>
          <td>${esc(p.sku || '-')}</td>
          <td>${money(p.purchase_price)}</td>
          <td>${money(p.selling_price)}</td>
          <td>${esc(p.gst_rate)}%</td>
          <td><span class="badge ${Number(p.current_stock) <= Number(p.low_stock_threshold) ? 'badge-danger' : 'badge-success'}">${esc(p.current_stock)} ${esc(p.unit)}</span></td>
          <td><button class="btn btn-sm btn-outline" onclick="window.__bm.adjustStock(${p.id}, '${esc(p.name)}')">Adjust Stock</button></td>
        </tr>
      `).join('') || '<tr><td colspan="7">No products found.</td></tr>';
    };
    $('#prodSearch').addEventListener('input', load);
    $('#lowStockOnly').addEventListener('change', load);
    $('#addProdBtn').addEventListener('click', () => {
      openModal('Add Product', `
        <form id="addProdForm" class="auth-form">
          <div class="form-grid">
            <label>Product Name *<input name="name" required></label>
            <label>SKU<input name="sku"></label>
            <label>Barcode<input name="barcode"></label>
            <label>Unit<input name="unit" value="PCS"></label>
            <label>Purchase Price<input name="purchase_price" type="number" step="0.01" value="0"></label>
            <label>Selling Price *<input name="selling_price" type="number" step="0.01" required></label>
            <label>GST Rate (%)<input name="gst_rate" type="number" step="0.01" value="18"></label>
            <label>Opening Stock<input name="opening_stock" type="number" step="0.01" value="0"></label>
            <label>Low Stock Alert<input name="low_stock_threshold" type="number" step="0.01" value="5"></label>
          </div>
          <button type="submit" class="btn btn-primary">Save Product</button>
        </form>
      `);
      $('#addProdForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          await Api.post('/products', Object.fromEntries(new FormData(e.target)));
          closeModal();
          toast('Product added!');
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
        <div class="card-header"><h3 class="card-title">Payment History</h3></div>
        <div class="table-wrap"><table>
          <thead><tr><th>Date</th><th>Direction</th><th>Party</th><th>Method</th><th>Amount</th><th>Ref #</th></tr></thead>
          <tbody>${(res.data || []).map((p) => `<tr><td>${esc(p.payment_date)}</td><td>${esc(p.payment_direction)}</td><td>${esc(p.party_type)} #${p.party_id}</td><td>${esc(p.payment_method)}</td><td>${money(p.amount)}</td><td>${esc(p.reference_number || '-')}</td></tr>`).join('') || '<tr><td colspan="6">No payments recorded.</td></tr>'}</tbody>
        </table></div>
      </div>
    `;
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

  async function renderSubscriptions() {
    const [plansRes, curRes] = await Promise.all([Api.get('/subscriptions/plans', false), Api.get('/subscriptions/current', false)]);
    const plans = plansRes.data || [];
    const cur = curRes.data;
    $('#mainContent').innerHTML = `
      <div class="card" style="margin-bottom:16px;">
        <h3 class="card-title">Current Plan: ${esc(cur.effective_plan?.name)}</h3>
        <p style="color:var(--text-muted);font-size:13px;">Businesses Used: ${cur.usage?.businesses_used} / ${cur.effective_plan?.max_businesses} | Max Products: ${cur.effective_plan?.max_products} | Max Invoices/mo: ${cur.effective_plan?.max_invoices_per_month}</p>
      </div>
      <div class="grid-4">
        ${plans.map((pl) => `
          <div class="card">
            <h3 style="margin-top:0;">${esc(pl.name)}</h3>
            <div class="kpi-value">${money(pl.price_monthly)}<span style="font-size:12px;font-weight:400;">/mo</span></div>
            <p style="font-size:12px;color:var(--text-muted);">${esc(pl.description || '')}</p>
            <ul style="font-size:12px;padding-left:18px;">
              <li>Businesses: ${pl.max_businesses}</li>
              <li>Users/Biz: ${pl.max_users_per_business}</li>
              <li>Invoices/mo: ${pl.max_invoices_per_month}</li>
              <li>Products: ${pl.max_products}</li>
            </ul>
            ${pl.slug !== 'free' ? `<button class="btn btn-primary btn-block btn-sm" onclick="window.__bm.requestUpgrade(${pl.id}, '${esc(pl.name)}')">Request Upgrade</button>` : ''}
          </div>
        `).join('')}
      </div>
    `;
  }

  async function renderSettings() {
    const bizId = Api.getBusinessId();
    const res = await Api.get(`/businesses/${bizId}`);
    const b = res.data;
    $('#mainContent').innerHTML = `
      <div class="card">
        <div class="card-header"><h3 class="card-title">Business Settings</h3></div>
        <form id="bizSettingsForm" class="auth-form">
          <div class="form-grid">
            <label>Business Name<input name="name" value="${esc(b.name)}" required></label>
            <label>GSTIN<input name="gstin" value="${esc(b.gstin || '')}"></label>
            <label>State<input name="state" value="${esc(b.state || '')}"></label>
            <label>Phone<input name="phone" value="${esc(b.phone || '')}"></label>
            <label>Email<input name="email" value="${esc(b.email || '')}"></label>
            <label>Invoice Prefix<input name="invoice_prefix" value="${esc(b.invoice_prefix || 'INV')}"></label>
          </div>
          <label>Address<textarea name="address" rows="2">${esc(b.address || '')}</textarea></label>
          <label>Invoice Terms<textarea name="invoice_terms" rows="2">${esc(b.invoice_terms || '')}</textarea></label>
          <button type="submit" class="btn btn-primary" style="max-width:220px;">Save Settings</button>
        </form>
      </div>
    `;
    $('#bizSettingsForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        await Api.put(`/businesses/${bizId}`, Object.fromEntries(new FormData(e.target)));
        toast('Settings updated!');
        await loadSession();
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  async function renderAdmin() {
    const [stats, subs, users] = await Promise.all([
      Api.get('/admin/stats', false),
      Api.get('/admin/subscriptions', false),
      Api.get('/admin/users', false),
    ]);
    const st = stats.data;
    $('#mainContent').innerHTML = `
      <div class="grid-4">
        <div class="card"><div class="kpi-label">Total Users</div><div class="kpi-value">${st.total_users}</div></div>
        <div class="card"><div class="kpi-label">Total Businesses</div><div class="kpi-value">${st.total_businesses}</div></div>
        <div class="card"><div class="kpi-label">Active Subscriptions</div><div class="kpi-value">${st.active_subscriptions}</div></div>
        <div class="card"><div class="kpi-label">Pending Verifications</div><div class="kpi-value">${st.pending_subscriptions}</div></div>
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
  }

  window.__bm = {
    openPdf: async (id) => {
      try {
        const blob = await Api.fetchBlob(`/invoices/${id}/pdf`);
        window.open(URL.createObjectURL(blob), '_blank');
      } catch (err) { toast(err.message, 'error'); }
    },
    openPrint: async (id, mode) => {
      try {
        const blob = await Api.fetchBlob(`/invoices/${id}/print?mode=${mode}`);
        window.open(URL.createObjectURL(blob), '_blank');
      } catch (err) { toast(err.message, 'error'); }
    },
    viewCustLedger: async (id) => {
      const res = await Api.get(`/customers/${id}/ledger`);
      const d = res.data;
      openModal(`Ledger: ${d.customer.name}`, `
        <p><strong>Total Sales:</strong> ${money(d.summary.total_sales)} | <strong>Outstanding:</strong> ${money(d.summary.outstanding_balance)}</p>
        <div class="table-wrap"><table>
          <thead><tr><th>Invoice #</th><th>Date</th><th>Total</th><th>Paid</th><th>Balance</th></tr></thead>
          <tbody>${d.invoices.map((i) => `<tr><td>${esc(i.invoice_number)}</td><td>${esc(i.invoice_date)}</td><td>${money(i.grand_total)}</td><td>${money(i.amount_paid)}</td><td>${money(i.balance_due)}</td></tr>`).join('')}</tbody>
        </table></div>
      `);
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
    requestUpgrade: (planId, planName) => {
      openModal(`Upgrade to ${planName}`, `
        <form id="upgForm" class="auth-form">
          <label>Billing Cycle<select name="billing_cycle"><option value="monthly">Monthly</option><option value="yearly">Yearly</option></select></label>
          <label>Payment Method<select name="payment_method"><option value="upi">UPI</option><option value="bank_transfer">Bank Transfer</option></select></label>
          <label>Payment Reference / UTR *<input name="payment_reference" required placeholder="UTR123456789"></label>
          <button type="submit" class="btn btn-primary">Submit for Verification</button>
        </form>
      `);
      $('#upgForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const body = Object.fromEntries(new FormData(e.target));
        body.plan_id = planId;
        try { await Api.post('/subscriptions/upgrade', body, false); closeModal(); toast('Upgrade submitted!'); renderSubscriptions(); }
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
