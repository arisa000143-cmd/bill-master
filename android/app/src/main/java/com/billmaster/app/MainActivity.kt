package com.billmaster.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.billmaster.app.ui.screens.*
import com.billmaster.app.ui.theme.BillMasterTheme
import com.billmaster.app.viewmodel.MainViewModel
import com.google.android.gms.ads.MobileAds
import com.google.android.gms.ads.RequestConfiguration

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        try {
            val requestConfig = RequestConfiguration.Builder()
                .setTagForChildDirectedTreatment(RequestConfiguration.TAG_FOR_CHILD_DIRECTED_TREATMENT_UNSPECIFIED)
                .setTagForUnderAgeOfConsent(RequestConfiguration.TAG_FOR_UNDER_AGE_OF_CONSENT_FALSE)
                .setMaxAdContentRating(RequestConfiguration.MAX_AD_CONTENT_RATING_G)
                .build()
            MobileAds.setRequestConfiguration(requestConfig)
            MobileAds.initialize(this) {}
        } catch (_: Exception) {
        }
        setContent {
            BillMasterTheme {
                BillMasterApp()
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BillMasterApp(vm: MainViewModel = viewModel()) {
    val nav = rememberNavController()
    val backStack by nav.currentBackStackEntryAsState()
    val route = backStack?.destination?.route ?: "splash"

    val showChrome = route !in listOf("splash", "login", "register", "business_select")

    Scaffold(
        topBar = {
            if (showChrome) {
                TopAppBar(
                    title = { Text("BILL MASTER") },
                    actions = {
                        TextButton(onClick = { nav.navigate("inventory") }) { Text("Stock") }
                        TextButton(onClick = { nav.navigate("expenses") }) { Text("Expenses") }
                    }
                )
            }
        },
        bottomBar = {
            if (showChrome) {
                NavigationBar {
                    NavigationBarItem(selected = route == "dashboard", onClick = { nav.navigate("dashboard") }, icon = { Icon(Icons.Default.Home, null) }, label = { Text("Home") })
                    NavigationBarItem(selected = route == "invoices", onClick = { nav.navigate("invoices") }, icon = { Icon(Icons.Default.Receipt, null) }, label = { Text("Bills") })
                    NavigationBarItem(selected = route == "customers", onClick = { nav.navigate("customers") }, icon = { Icon(Icons.Default.People, null) }, label = { Text("Parties") })
                    NavigationBarItem(selected = route == "products", onClick = { nav.navigate("products") }, icon = { Icon(Icons.Default.Inventory, null) }, label = { Text("Items") })
                    NavigationBarItem(selected = route == "settings", onClick = { nav.navigate("settings") }, icon = { Icon(Icons.Default.Settings, null) }, label = { Text("More") })
                }
            }
        }
    ) { padding ->
        NavHost(navController = nav, startDestination = "splash", modifier = Modifier.padding(padding)) {
            composable("splash") { SplashScreen(vm) { dest -> nav.navigate(dest) { popUpTo("splash") { inclusive = true } } } }
            composable("login") { LoginScreen(vm, { nav.navigate("business_select") { popUpTo("login") { inclusive = true } } }, { nav.navigate("register") }) }
            composable("register") { RegisterScreen(vm, { nav.navigate("business_select") { popUpTo("register") { inclusive = true } } }, { nav.popBackStack() }) }
            composable("business_select") { BusinessSelectScreen(vm) { nav.navigate("dashboard") { popUpTo("business_select") { inclusive = true } } } }
            composable("dashboard") { DashboardScreen(vm) { nav.navigate(it) } }
            composable("create_invoice") {
                CreateInvoiceScreen(vm, preselectedCustomerId = null) {
                    nav.navigate("invoices") { popUpTo("create_invoice") { inclusive = true } }
                }
            }
            composable(
                route = "create_invoice/{customerId}",
                arguments = listOf(navArgument("customerId") { type = NavType.LongType })
            ) { entry ->
                val cid = entry.arguments?.getLong("customerId")
                CreateInvoiceScreen(vm, preselectedCustomerId = cid) {
                    nav.navigate("invoices") { popUpTo("create_invoice/{customerId}") { inclusive = true } }
                }
            }
            composable("invoices") { InvoiceHistoryScreen(vm) { nav.navigate("create_invoice") } }
            composable("customers") { CustomerListScreen(vm) { customerId -> nav.navigate("customer_profile/$customerId") } }
            composable(
                route = "customer_profile/{customerId}",
                arguments = listOf(navArgument("customerId") { type = NavType.LongType })
            ) { entry ->
                val customerId = entry.arguments?.getLong("customerId") ?: 0L
                CustomerProfileScreen(
                    customerId = customerId,
                    viewModel = vm,
                    onBack = { nav.popBackStack() },
                    onCreateBillForCustomer = { cId -> nav.navigate("create_invoice/$cId") }
                )
            }
            composable("products") { ProductListScreen(vm) }
            composable("inventory") { InventoryScreen(vm) }
            composable("expenses") { ExpensesScreen(vm) }
            composable("reports") { ReportsScreen(vm) }
            composable("settings") { SettingsScreen(vm, { nav.navigate("business_select") }, { nav.navigate("login") { popUpTo(0) } }) }
        }
    }
}
