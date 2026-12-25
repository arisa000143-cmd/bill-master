package com.billmaster.app.viewmodel

import android.app.Application
import android.content.Context
import android.content.Intent
import android.print.PrintAttributes
import android.print.PrintManager
import android.print.PrintDocumentAdapter
import android.print.PageRange
import android.print.PrintDocumentInfo
import android.os.CancellationSignal
import android.os.ParcelFileDescriptor
import androidx.core.content.FileProvider
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.billmaster.app.data.api.*
import com.billmaster.app.data.local.AppDatabase
import com.billmaster.app.data.local.CachedBusinessEntity
import com.billmaster.app.data.local.CachedProductEntity
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.io.FileInputStream
import java.io.FileOutputStream

data class UiState(
    val loading: Boolean = false,
    val error: String? = null,
    val message: String? = null,
    val user: UserDto? = null,
    val businesses: List<BusinessDto> = emptyList(),
    val activeBusiness: BusinessDto? = null,
    val dashboard: DashboardDto? = null,
    val invoices: List<InvoiceSummaryDto> = emptyList(),
    val customers: List<CustomerDto> = emptyList(),
    val products: List<ProductDto> = emptyList(),
    val expenses: List<ExpenseDto> = emptyList(),
    val pnlReport: PnlReportDto? = null,
    val plans: List<PlanDto> = emptyList(),
    val activePlan: PlanDto? = null
)

class MainViewModel(application: Application) : AndroidViewModel(application) {
    private val prefs = application.getSharedPreferences("bill_master_prefs", Context.MODE_PRIVATE)
    private val dao = AppDatabase.get(application).dao()

    private val _state = MutableStateFlow(UiState())
    val state: StateFlow<UiState> = _state

    init {
        val savedToken = prefs.getString("access_token", null)
        if (!savedToken.isNullOrBlank()) {
            RetrofitClient.accessToken = savedToken
            val savedBiz = prefs.getLong("business_id", -1L)
            if (savedBiz > 0) RetrofitClient.activeBusinessId = savedBiz
        }
    }

    fun hasToken(): Boolean = !RetrofitClient.accessToken.isNullOrBlank()

    fun clearFeedback() {
        _state.value = _state.value.copy(error = null, message = null)
    }

    fun login(email: String, password: String, onSuccess: () -> Unit) {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)
            try {
                val res = RetrofitClient.api.login(LoginRequest(email.trim(), password))
                val payload = res.data ?: throw IllegalStateException("Empty login response")
                RetrofitClient.accessToken = payload.tokens.accessToken
                prefs.edit().putString("access_token", payload.tokens.accessToken).apply()
                loadSession()
                onSuccess()
            } catch (e: Exception) {
                _state.value = _state.value.copy(loading = false, error = e.message ?: "Login failed")
            }
        }
    }

    fun register(name: String, email: String, phone: String?, password: String, onSuccess: () -> Unit) {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)
            try {
                val res = RetrofitClient.api.register(RegisterRequest(name.trim(), email.trim(), phone?.trim(), password))
                val payload = res.data ?: throw IllegalStateException("Empty registration response")
                RetrofitClient.accessToken = payload.tokens.accessToken
                prefs.edit().putString("access_token", payload.tokens.accessToken).apply()
                loadSession()
                onSuccess()
            } catch (e: Exception) {
                _state.value = _state.value.copy(loading = false, error = e.message ?: "Registration failed")
            }
        }
    }

    fun loadSession() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true)
            try {
                val me = RetrofitClient.api.me().data ?: throw IllegalStateException("Session invalid")
                val businesses = me.businesses
                dao.upsertBusinesses(businesses.map { CachedBusinessEntity(it.id, it.name, it.state, it.gstin, it.role) })

                val activeBiz = businesses.firstOrNull { it.id == RetrofitClient.activeBusinessId } ?: businesses.firstOrNull()
                if (activeBiz != null) {
                    RetrofitClient.activeBusinessId = activeBiz.id
                    prefs.edit().putLong("business_id", activeBiz.id).apply()
                }
                _state.value = _state.value.copy(
                    loading = false,
                    user = me.user,
                    businesses = businesses,
                    activeBusiness = activeBiz,
                    activePlan = me.plan
                )
                if (activeBiz != null) refreshBusinessData()
            } catch (e: Exception) {
                val cachedBiz = dao.getBusinesses().map { BusinessDto(it.id, it.name, it.gstin, it.state, null, null, null, null, it.role) }
                _state.value = _state.value.copy(loading = false, businesses = cachedBiz, error = e.message)
            }
        }
    }

    fun selectBusiness(business: BusinessDto) {
        RetrofitClient.activeBusinessId = business.id
        prefs.edit().putLong("business_id", business.id).apply()
        _state.value = _state.value.copy(activeBusiness = business)
        refreshBusinessData()
    }

    fun createBusiness(name: String, stateStr: String?, gstin: String?, phone: String?, onDone: () -> Unit) {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)
            try {
                val biz = RetrofitClient.api.createBusiness(CreateBusinessRequest(name, stateStr, gstin, phone)).data
                if (biz != null) {
                    RetrofitClient.activeBusinessId = biz.id
                    prefs.edit().putLong("business_id", biz.id).apply()
                }
                loadSession()
                onDone()
            } catch (e: Exception) {
                _state.value = _state.value.copy(loading = false, error = e.message)
            }
        }
    }

    fun refreshBusinessData() {
        val bizId = RetrofitClient.activeBusinessId ?: return
        viewModelScope.launch {
            try {
                val dash = RetrofitClient.api.getDashboard().data
                val invs = RetrofitClient.api.getInvoices().data ?: emptyList()
                val custs = RetrofitClient.api.getCustomers().data ?: emptyList()
                val prods = RetrofitClient.api.getProducts().data ?: emptyList()
                val exps = RetrofitClient.api.getExpenses().data ?: emptyList()
                val pnl = RetrofitClient.api.getProfitAndLoss().data
                val plans = RetrofitClient.api.getPlans().data ?: emptyList()

                dao.upsertProducts(prods.map {
                    CachedProductEntity(it.id, bizId, it.name, it.sku, it.sellingPrice, it.gstRate, it.currentStock)
                })

                _state.value = _state.value.copy(
                    dashboard = dash,
                    invoices = invs,
                    customers = custs,
                    products = prods,
                    expenses = exps,
                    pnlReport = pnl,
                    plans = plans
                )
            } catch (e: Exception) {
                val cachedProds = dao.getProducts(bizId).map {
                    ProductDto(it.id, it.name, it.sku, "PCS", "0", it.sellingPrice, it.gstRate, it.currentStock, "5")
                }
                _state.value = _state.value.copy(products = cachedProds, error = e.message)
            }
        }
    }

    fun createCustomer(name: String, phone: String?, stateStr: String?, gstin: String?) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.createCustomer(CreateCustomerRequest(name, phone, stateStr, gstin))
                _state.value = _state.value.copy(message = "Customer added")
                refreshBusinessData()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun createProduct(name: String, sku: String?, sell: Double, buy: Double, gst: Double, stock: Double) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.createProduct(CreateProductRequest(name, sku, sell, buy, gst, stock))
                _state.value = _state.value.copy(message = "Product added")
                refreshBusinessData()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun adjustStock(productId: Long, type: String, qty: Double, notes: String?) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.adjustStock(productId, StockAdjustRequest(type, qty, notes))
                _state.value = _state.value.copy(message = "Stock updated")
                refreshBusinessData()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun createExpense(title: String, amount: Double, date: String, method: String) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.createExpense(CreateExpenseRequest(title, amount, date, method))
                _state.value = _state.value.copy(message = "Expense recorded")
                refreshBusinessData()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun createInvoice(
        customerId: Long,
        type: String,
        date: String,
        discountType: String,
        discountValue: Double,
        paid: Double,
        items: List<InvoiceItemInput>,
        onDone: () -> Unit
    ) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.createInvoice(
                    CreateInvoiceRequest(customerId, type, date, discountType, discountValue, paid, items)
                )
                _state.value = _state.value.copy(message = "Invoice created")
                refreshBusinessData()
                onDone()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun recordPayment(partyId: Long, invoiceId: Long?, amount: Double, method: String = "upi") {
        viewModelScope.launch {
            try {
                RetrofitClient.api.createPayment(
                    CreatePaymentRequest(
                        paymentDirection = "in",
                        partyType = "customer",
                        partyId = partyId,
                        invoiceId = invoiceId,
                        amount = amount,
                        paymentDate = java.time.LocalDate.now().toString(),
                        paymentMethod = method
                    )
                )
                _state.value = _state.value.copy(message = "Payment recorded")
                refreshBusinessData()
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun shareOnWhatsApp(context: Context, rawPhone: String?, message: String) {
        val digits = rawPhone?.filter { it.isDigit() } ?: ""
        val waPhone = when {
            digits.length == 10 -> "91$digits"
            digits.length > 10 -> digits
            else -> ""
        }
        try {
            if (waPhone.isNotEmpty()) {
                val url = "https://wa.me/$waPhone?text=" + android.net.Uri.encode(message)
                val intent = Intent(Intent.ACTION_VIEW, android.net.Uri.parse(url))
                context.startActivity(intent)
            } else {
                val intent = Intent(Intent.ACTION_SEND).apply {
                    type = "text/plain"
                    putExtra(Intent.EXTRA_TEXT, message)
                    setPackage("com.whatsapp")
                }
                try {
                    context.startActivity(intent)
                } catch (_: Exception) {
                    context.startActivity(Intent.createChooser(Intent(Intent.ACTION_SEND).apply {
                        type = "text/plain"
                        putExtra(Intent.EXTRA_TEXT, message)
                    }, "Share Bill"))
                }
            }
        } catch (e: Exception) {
            _state.value = _state.value.copy(error = e.message ?: "Could not open WhatsApp")
        }
    }

    fun shareOrPrintInvoicePdf(context: Context, invoiceId: Long, invoiceNumber: String, print: Boolean) {
        viewModelScope.launch {
            try {
                val pdfFile = withContext(Dispatchers.IO) {
                    val body = RetrofitClient.api.downloadInvoicePdf(invoiceId)
                    val dir = File(context.cacheDir, "pdfs").apply { mkdirs() }
                    val file = File(dir, "${invoiceNumber.replace("/", "_")}.pdf")
                    body.byteStream().use { input ->
                        FileOutputStream(file).use { output -> input.copyTo(output) }
                    }
                    file
                }

                if (print) {
                    val printManager = context.getSystemService(Context.PRINT_SERVICE) as PrintManager
                    val adapter = object : PrintDocumentAdapter() {
                        override fun onLayout(
                            oldAttributes: PrintAttributes?,
                            newAttributes: PrintAttributes?,
                            cancellationSignal: CancellationSignal?,
                            callback: LayoutResultCallback,
                            extras: android.os.Bundle?
                        ) {
                            if (cancellationSignal?.isCanceled == true) {
                                callback.onLayoutCancelled()
                                return
                            }
                            val info = PrintDocumentInfo.Builder(pdfFile.name)
                                .setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT)
                                .build()
                            callback.onLayoutFinished(info, true)
                        }

                        override fun onWrite(
                            pages: Array<out PageRange>?,
                            destination: ParcelFileDescriptor,
                            cancellationSignal: CancellationSignal?,
                            callback: WriteResultCallback
                        ) {
                            try {
                                FileInputStream(pdfFile).use { input ->
                                    FileOutputStream(destination.fileDescriptor).use { output ->
                                        input.copyTo(output)
                                    }
                                }
                                callback.onWriteFinished(arrayOf(PageRange.ALL_PAGES))
                            } catch (e: Exception) {
                                callback.onWriteFailed(e.message)
                            }
                        }
                    }
                    printManager.print("BILL_MASTER_$invoiceNumber", adapter, null)
                } else {
                    val uri = FileProvider.getUriForFile(context, "${context.packageName}.fileprovider", pdfFile)
                    val shareIntent = Intent(Intent.ACTION_SEND).apply {
                        this.type = "application/pdf"
                        putExtra(Intent.EXTRA_STREAM, uri)
                        addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                    }
                    context.startActivity(Intent.createChooser(shareIntent, "Share Invoice $invoiceNumber"))
                }
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message ?: "PDF error")
            }
        }
    }

    fun requestUpgrade(planId: Long, cycle: String, reference: String) {
        viewModelScope.launch {
            try {
                RetrofitClient.api.requestUpgrade(UpgradeRequest(planId, cycle, "upi", reference))
                _state.value = _state.value.copy(message = "Upgrade submitted for verification")
            } catch (e: Exception) {
                _state.value = _state.value.copy(error = e.message)
            }
        }
    }

    fun logout(onDone: () -> Unit) {
        viewModelScope.launch {
            try { RetrofitClient.api.logout() } catch (_: Exception) {}
            RetrofitClient.accessToken = null
            RetrofitClient.activeBusinessId = null
            prefs.edit().clear().apply()
            dao.clearBusinesses()
            dao.clearProducts()
            _state.value = UiState()
            onDone()
        }
    }
}
