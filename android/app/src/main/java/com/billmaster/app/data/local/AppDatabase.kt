package com.billmaster.app.data.local

import android.content.Context
import androidx.room.Dao
import androidx.room.Database
import androidx.room.Insert
import androidx.room.OnConflictStrategy
import androidx.room.Query
import androidx.room.Room
import androidx.room.RoomDatabase

@Dao
interface BillMasterDao {
    @Query("SELECT * FROM cached_businesses")
    suspend fun getBusinesses(): List<CachedBusinessEntity>

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsertBusinesses(items: List<CachedBusinessEntity>)

    @Query("SELECT * FROM cached_products WHERE businessId = :businessId")
    suspend fun getProducts(businessId: Long): List<CachedProductEntity>

    @Insert(onConflict = OnConflictStrategy.REPLACE)
    suspend fun upsertProducts(items: List<CachedProductEntity>)

    @Query("DELETE FROM cached_businesses")
    suspend fun clearBusinesses()

    @Query("DELETE FROM cached_products")
    suspend fun clearProducts()
}

@Database(entities = [CachedBusinessEntity::class, CachedProductEntity::class], version = 1, exportSchema = false)
abstract class AppDatabase : RoomDatabase() {
    abstract fun dao(): BillMasterDao

    companion object {
        @Volatile
        private var INSTANCE: AppDatabase? = null

        fun get(context: Context): AppDatabase =
            INSTANCE ?: synchronized(this) {
                INSTANCE ?: Room.databaseBuilder(
                    context.applicationContext,
                    AppDatabase::class.java,
                    "bill_master_cache.db"
                ).build().also { INSTANCE = it }
            }
    }
}
