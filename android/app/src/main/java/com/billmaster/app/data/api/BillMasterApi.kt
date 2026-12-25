package com.billmaster.app.data.api

import okhttp3.ResponseBody
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.PUT
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Streaming

interface BillMasterApi {
    @POST("auth/login")
    suspend fun login(@Body body: LoginRequest): ApiResponse<AuthPayload>

    @POST("auth/register")
    suspend fun register(@Body body: RegisterRequest): ApiResponse<AuthPayload>

    @POST("auth/logout")
    suspend fun logout(): ApiResponse<Any?>

    @GET("auth/me")
    suspend fun me(): ApiResponse<MePayload>

    @GET("businesses")
    suspend fun getBusinesses(): ApiResponse<List<BusinessDto>>

    @POST("businesses")
    suspend fun createBusiness(@Body body: CreateBusinessRequest): ApiResponse<BusinessDto>

    @PUT("businesses/{id}")
    suspend fun updateBusiness(@Path("id") id: Long, @Body body: CreateBusinessRequest): ApiResponse<BusinessDto>

    @GET("reports/dashboard")
    suspend fun getDashboard(): ApiResponse<DashboardDto>

    @GET("reports/profit-loss")
    suspend fun getProfitAndLoss(): ApiResponse<PnlReportDto>

    @GET("invoices")
    suspend fun getInvoices(@Query("per_page") perPage: Int = 50): ApiResponse<List<InvoiceSummaryDto>>

    @POST("invoices")
    suspend fun createInvoice(@Body body: CreateInvoiceRequest): ApiResponse<Any>

    @Streaming
    @GET("invoices/{id}/pdf")
    suspend fun downloadInvoicePdf(@Path("id") id: Long): ResponseBody

    @GET("customers")
    suspend fun getCustomers(@Query("per_page") perPage: Int = 100): ApiResponse<List<CustomerDto>>

    @POST("customers")
    suspend fun createCustomer(@Body body: CreateCustomerRequest): ApiResponse<CustomerDto>

    @GET("products")
    suspend fun getProducts(@Query("per_page") perPage: Int = 100): ApiResponse<List<ProductDto>>

    @POST("products")
    suspend fun createProduct(@Body body: CreateProductRequest): ApiResponse<ProductDto>

    @POST("products/{id}/stock-adjust")
    suspend fun adjustStock(@Path("id") id: Long, @Body body: StockAdjustRequest): ApiResponse<Any>

    @GET("expenses")
    suspend fun getExpenses(@Query("per_page") perPage: Int = 50): ApiResponse<List<ExpenseDto>>

    @POST("expenses")
    suspend fun createExpense(@Body body: CreateExpenseRequest): ApiResponse<ExpenseDto>

    @POST("payments")
    suspend fun createPayment(@Body body: CreatePaymentRequest): ApiResponse<Any>

    @GET("subscriptions/plans")
    suspend fun getPlans(): ApiResponse<List<PlanDto>>

    @POST("subscriptions/upgrade")
    suspend fun requestUpgrade(@Body body: UpgradeRequest): ApiResponse<Any>
}
