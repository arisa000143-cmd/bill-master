package com.billmaster.app.data.api

import com.billmaster.app.BuildConfig
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object RetrofitClient {
    @Volatile
    var accessToken: String? = null

    @Volatile
    var activeBusinessId: Long? = null

    private val authInterceptor = Interceptor { chain ->
        val reqBuilder = chain.request().newBuilder()
            .addHeader("Accept", "application/json")
        accessToken?.let { reqBuilder.addHeader("Authorization", "Bearer $it") }
        activeBusinessId?.let { reqBuilder.addHeader("X-Business-Id", it.toString()) }
        chain.proceed(reqBuilder.build())
    }

    private val okHttp = OkHttpClient.Builder()
        .addInterceptor(authInterceptor)
        .addInterceptor(HttpLoggingInterceptor().apply {
            level = if (BuildConfig.DEBUG) HttpLoggingInterceptor.Level.BASIC else HttpLoggingInterceptor.Level.NONE
        })
        .connectTimeout(60, TimeUnit.SECONDS)
        .readTimeout(60, TimeUnit.SECONDS)
        .build()

    val api: BillMasterApi by lazy {
        Retrofit.Builder()
            .baseUrl(BuildConfig.API_BASE_URL)
            .client(okHttp)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(BillMasterApi::class.java)
    }
}
