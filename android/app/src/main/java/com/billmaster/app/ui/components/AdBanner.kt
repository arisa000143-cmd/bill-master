package com.billmaster.app.ui.components

import android.os.Bundle
import androidx.compose.foundation.layout.*
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.billmaster.app.data.api.AdsConfigDto
import com.google.ads.mediation.admob.AdMobAdapter
import com.google.android.gms.ads.AdListener
import com.google.android.gms.ads.AdRequest
import com.google.android.gms.ads.AdSize
import com.google.android.gms.ads.AdView
import com.google.android.gms.ads.LoadAdError

private val ALLOWED_AD_PLACEMENTS = setOf("dashboard", "items", "customers", "reports")
private const val TEST_BANNER_UNIT_ID = "ca-app-pub-3940256099942544/6300978111"

@Composable
fun AdBanner(
    placement: String,
    adsConfig: AdsConfigDto?,
    modifier: Modifier = Modifier
) {
    if (placement !in ALLOWED_AD_PLACEMENTS) return
    if (adsConfig == null || !adsConfig.adsEnabled) return
    if (adsConfig.placements?.get(placement) != true) return

    val unitId = adsConfig.bannerUnits?.get(placement)?.takeIf { it.isNotBlank() } ?: TEST_BANNER_UNIT_ID
    var adFailed by remember(placement, unitId) { mutableStateOf(false) }

    Column(
        modifier = modifier.fillMaxWidth(),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Text(
            text = "Advertisement",
            style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant
        )
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .height(56.dp),
            contentAlignment = Alignment.Center
        ) {
            if (!adFailed) {
                AndroidView(
                    modifier = Modifier.fillMaxWidth().height(56.dp),
                    factory = { ctx ->
                        AdView(ctx).apply {
                            setAdSize(AdSize.BANNER)
                            adUnitId = unitId
                            adListener = object : AdListener() {
                                override fun onAdFailedToLoad(error: LoadAdError) {
                                    adFailed = true
                                }
                            }
                            try {
                                val builder = AdRequest.Builder()
                                if (adsConfig.consentRequired) {
                                    val extras = Bundle().apply { putString("npa", "1") }
                                    builder.addNetworkExtrasBundle(AdMobAdapter::class.java, extras)
                                }
                                loadAd(builder.build())
                            } catch (_: Exception) {
                                adFailed = true
                            }
                        }
                    }
                )
            }
        }
    }
}
