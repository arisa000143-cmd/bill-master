package com.billmaster.app.data.local

import androidx.room.Entity
import androidx.room.PrimaryKey

@Entity(tableName = "cached_businesses")
data class CachedBusinessEntity(
    @PrimaryKey val id: Long,
    val name: String,
    val state: String?,
    val gstin: String?,
    val role: String?
)

@Entity(tableName = "cached_products")
data class CachedProductEntity(
    @PrimaryKey val id: Long,
    val businessId: Long,
    val name: String,
    val sku: String?,
    val sellingPrice: String,
    val gstRate: String,
    val currentStock: String
)
