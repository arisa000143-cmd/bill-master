package com.billmaster.app.data.api

import com.google.gson.annotations.SerializedName

data class ApiResponse<T>(
    val success: Boolean,
    val message: String,
    val data: T?
)

data class AuthTokens(
    @SerializedName("access_token") val accessToken: String,
    @SerializedName("refresh_token") val refreshToken: String,
    @SerializedName("token_type") val tokenType: String
)

data class UserDto(
    val id: Long,
    val name: String,
    val email: String,
    val phone: String?,
    @SerializedName("system_role") val systemRole: String
)

data class AuthPayload(
    val user: UserDto,
    val tokens: AuthTokens
)

data class MePayload(
    val user: UserDto,
    val plan: PlanDto?,
    val businesses: List<BusinessDto>
)

data class AdsConfigDto(
    @SerializedName("ads_enabled") val adsEnabled: Boolean = false,
    @SerializedName("android_app_id") val androidAppId: String? = null,
    @SerializedName("banner_units") val bannerUnits: Map<String, String?>? = null,
    val placements: Map<String, Boolean>? = null,
    @SerializedName("consent_required") val consentRequired: Boolean = false
)

data class BusinessDto(
    val id: Long,
    val name: String,
    @SerializedName("gst_registered") val gstRegistered: Boolean = false,
    val gstin: String?,
    val state: String?,
    val phone: String?,
    val email: String?,
    val address: String?,
    @SerializedName("invoice_prefix") val invoicePrefix: String? = "BM",
    @SerializedName("starting_invoice_number") val startingInvoiceNumber: Int = 1,
    @SerializedName("next_invoice_number") val nextInvoiceNumber: Int = 1,
    val role: String?
)

data class DashboardDto(
    @SerializedName("today_sales") val todaySales: String,
    @SerializedName("monthly_sales") val monthlySales: String,
    @SerializedName("total_sales") val totalSales: String = "0.00",
    @SerializedName("payments_received") val paymentsReceived: String = "0.00",
    @SerializedName("monthly_expenses") val monthlyExpenses: String,
    @SerializedName("monthly_estimated_profit") val monthlyEstimatedProfit: String,
    @SerializedName("total_invoices") val totalInvoices: Int,
    @SerializedName("pending_payments") val pendingPayments: String,
    @SerializedName("outstanding_amount") val outstandingAmount: String = "0.00",
    @SerializedName("overdue_count") val overdueCount: Int = 0,
    @SerializedName("total_customers") val totalCustomers: Int,
    @SerializedName("total_products") val totalProducts: Int,
    @SerializedName("low_stock_count") val lowStockCount: Int,
    @SerializedName("recent_transactions") val recentTransactions: List<InvoiceSummaryDto>
)

data class InvoiceSummaryDto(
    val id: Long,
    @SerializedName("invoice_number") val invoiceNumber: String,
    @SerializedName("invoice_type") val invoiceType: String,
    @SerializedName("invoice_date") val invoiceDate: String,
    @SerializedName("grand_total") val grandTotal: String,
    @SerializedName("amount_paid") val amountPaid: String? = null,
    @SerializedName("balance_due") val balanceDue: String?,
    @SerializedName("payment_status") val paymentStatus: String,
    @SerializedName("customer_id") val customerId: Long?,
    @SerializedName("customer_name") val customerName: String?,
    @SerializedName("customer_phone") val customerPhone: String?
)

data class CreatedInvoiceResponseDto(
    val invoice: InvoiceSummaryDto,
    val customer: CustomerDto? = null
)

data class CustomerDto(
    val id: Long,
    val name: String,
    val phone: String?,
    val address: String? = null,
    val state: String? = null,
    val gstin: String? = null,
    @SerializedName("total_sales") val totalSales: String? = null,
    @SerializedName("outstanding_balance") val outstandingBalance: String? = null
)

data class CustomerLedgerSummaryDto(
    @SerializedName("opening_balance") val openingBalance: String = "0.00",
    @SerializedName("total_bills") val totalBills: Int = 0,
    @SerializedName("total_sales") val totalSales: String = "0.00",
    @SerializedName("total_paid") val totalPaid: String = "0.00",
    @SerializedName("outstanding_balance") val outstandingBalance: String = "0.00",
    @SerializedName("pending_balance") val pendingBalance: String = "0.00"
)

data class LedgerTransactionDto(
    val kind: String,
    val id: Long,
    val number: String,
    val date: String,
    val amount: String,
    val paid: String? = null,
    val balance: String? = null,
    val method: String? = null,
    @SerializedName("reference_number") val referenceNumber: String? = null,
    val status: String? = null
)

data class CustomerLedgerDto(
    val customer: CustomerDto,
    val summary: CustomerLedgerSummaryDto,
    val invoices: List<InvoiceSummaryDto>,
    val transactions: List<LedgerTransactionDto>? = null
)

data class ContactImportItem(
    val name: String,
    val phone: String,
    val address: String = ""
)

data class ImportContactsRequest(
    val contacts: List<ContactImportItem>
)

data class ImportContactsResultDto(
    @SerializedName("imported_count") val importedCount: Int = 0,
    @SerializedName("duplicate_count") val duplicateCount: Int = 0,
    @SerializedName("invalid_count") val invalidCount: Int = 0
)

data class ProductDto(
    val id: Long,
    val name: String,
    val sku: String?,
    val unit: String,
    @SerializedName("purchase_price") val purchasePrice: String,
    @SerializedName("selling_price") val sellingPrice: String,
    @SerializedName("gst_rate") val gstRate: String,
    @SerializedName("current_stock") val currentStock: String,
    @SerializedName("low_stock_threshold") val lowStockThreshold: String,
    @SerializedName("item_type") val itemType: String = "product",
    @SerializedName("hsn_sac") val hsnSac: String? = null,
    val barcode: String? = null,
    @SerializedName("imei_serial") val imeiSerial: String? = null
)

data class ExpenseDto(
    val id: Long,
    val title: String,
    val amount: String,
    @SerializedName("expense_date") val expenseDate: String,
    @SerializedName("payment_method") val paymentMethod: String
)

data class PnlReportDto(
    @SerializedName("gross_sales") val grossSales: String,
    @SerializedName("tax_collected") val taxCollected: String,
    @SerializedName("net_sales") val netSales: String,
    @SerializedName("net_purchases") val netPurchases: String,
    @SerializedName("total_expenses") val totalExpenses: String,
    @SerializedName("actual_net_profit") val actualNetProfit: String
)

data class PlanDto(
    val id: Long,
    val slug: String,
    val name: String,
    val description: String?,
    @SerializedName("price_monthly") val priceMonthly: String,
    @SerializedName("price_yearly") val priceYearly: String,
    @SerializedName("max_businesses") val maxBusinesses: Int,
    @SerializedName("max_users_per_business") val maxUsersPerBusiness: Int,
    @SerializedName("max_invoices_per_month") val maxInvoicesPerMonth: Int,
    @SerializedName("max_products") val maxProducts: Int
)

data class LoginRequest(val email: String, val password: String, @SerializedName("device_name") val deviceName: String = "android")
data class RegisterRequest(val name: String, val email: String, val phone: String?, val password: String, @SerializedName("device_name") val deviceName: String = "android")
data class CreateBusinessRequest(
    val name: String,
    val state: String?,
    @SerializedName("gst_registered") val gstRegistered: Boolean = false,
    val gstin: String? = null,
    val phone: String? = null,
    val address: String? = null,
    @SerializedName("invoice_prefix") val invoicePrefix: String = "BM",
    @SerializedName("starting_invoice_number") val startingInvoiceNumber: Int = 1
)
data class CreateCustomerRequest(
    val name: String,
    val phone: String,
    val address: String
)
data class CreateProductRequest(
    val name: String,
    val sku: String?,
    @SerializedName("selling_price") val sellingPrice: Double,
    @SerializedName("purchase_price") val purchasePrice: Double,
    @SerializedName("gst_rate") val gstRate: Double,
    @SerializedName("opening_stock") val openingStock: Double,
    @SerializedName("item_type") val itemType: String = "product",
    @SerializedName("hsn_sac") val hsnSac: String? = null,
    val barcode: String? = null,
    @SerializedName("imei_serial") val imeiSerial: String? = null
)
data class StockAdjustRequest(val type: String, val quantity: Double, val notes: String?)
data class CreateExpenseRequest(val title: String, val amount: Double, @SerializedName("expense_date") val expenseDate: String, @SerializedName("payment_method") val paymentMethod: String)
data class InvoiceItemInput(
    @SerializedName("product_id") val productId: Long?,
    @SerializedName("item_name") val itemName: String,
    val quantity: Double,
    val rate: Double,
    @SerializedName("gst_rate") val gstRate: Double
)
data class PaymentSplitInput(
    val method: String,
    val amount: Double,
    @SerializedName("reference_number") val referenceNumber: String? = null
)
data class CreateInvoiceRequest(
    @SerializedName("customer_id") val customerId: Long,
    @SerializedName("invoice_type") val invoiceType: String,
    @SerializedName("is_gst") val isGst: Boolean = false,
    @SerializedName("invoice_date") val invoiceDate: String,
    @SerializedName("discount_type") val discountType: String = "flat",
    @SerializedName("discount_value") val discountValue: Double = 0.0,
    @SerializedName("amount_paid") val amountPaid: Double,
    @SerializedName("payment_method") val paymentMethod: String = "cash",
    val items: List<InvoiceItemInput>,
    @SerializedName("walk_in") val walkIn: Boolean = false,
    @SerializedName("payment_splits") val paymentSplits: List<PaymentSplitInput>? = null
)
data class CreatePaymentRequest(
    @SerializedName("payment_direction") val paymentDirection: String = "in",
    @SerializedName("party_type") val partyType: String = "customer",
    @SerializedName("party_id") val partyId: Long,
    @SerializedName("invoice_id") val invoiceId: Long?,
    val amount: Double,
    @SerializedName("payment_date") val paymentDate: String,
    @SerializedName("payment_method") val paymentMethod: String = "upi"
)
data class UpgradeRequest(@SerializedName("plan_id") val planId: Long, @SerializedName("billing_cycle") val billingCycle: String, @SerializedName("payment_method") val paymentMethod: String, @SerializedName("payment_reference") val paymentReference: String)
