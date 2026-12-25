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

data class BusinessDto(
    val id: Long,
    val name: String,
    val gstin: String?,
    val state: String?,
    val phone: String?,
    val email: String?,
    val address: String?,
    @SerializedName("invoice_prefix") val invoicePrefix: String?,
    val role: String?
)

data class DashboardDto(
    @SerializedName("today_sales") val todaySales: String,
    @SerializedName("monthly_sales") val monthlySales: String,
    @SerializedName("monthly_expenses") val monthlyExpenses: String,
    @SerializedName("monthly_estimated_profit") val monthlyEstimatedProfit: String,
    @SerializedName("total_invoices") val totalInvoices: Int,
    @SerializedName("pending_payments") val pendingPayments: String,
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
    @SerializedName("balance_due") val balanceDue: String?,
    @SerializedName("payment_status") val paymentStatus: String,
    @SerializedName("customer_id") val customerId: Long?,
    @SerializedName("customer_name") val customerName: String?,
    @SerializedName("customer_phone") val customerPhone: String?
)

data class CustomerDto(
    val id: Long,
    val name: String,
    val phone: String?,
    val state: String?,
    val gstin: String?,
    @SerializedName("total_sales") val totalSales: String?,
    @SerializedName("outstanding_balance") val outstandingBalance: String?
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
    @SerializedName("low_stock_threshold") val lowStockThreshold: String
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
data class CreateBusinessRequest(val name: String, val state: String?, val gstin: String?, val phone: String?)
data class CreateCustomerRequest(val name: String, val phone: String?, val state: String?, val gstin: String?)
data class CreateProductRequest(
    val name: String,
    val sku: String?,
    @SerializedName("selling_price") val sellingPrice: Double,
    @SerializedName("purchase_price") val purchasePrice: Double,
    @SerializedName("gst_rate") val gstRate: Double,
    @SerializedName("opening_stock") val openingStock: Double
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
data class CreateInvoiceRequest(
    @SerializedName("customer_id") val customerId: Long,
    @SerializedName("invoice_type") val invoiceType: String,
    @SerializedName("invoice_date") val invoiceDate: String,
    @SerializedName("discount_type") val discountType: String = "flat",
    @SerializedName("discount_value") val discountValue: Double = 0.0,
    @SerializedName("amount_paid") val amountPaid: Double,
    val items: List<InvoiceItemInput>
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
