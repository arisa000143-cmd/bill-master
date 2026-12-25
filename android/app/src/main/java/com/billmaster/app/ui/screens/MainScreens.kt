package com.billmaster.app.ui.screens

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.billmaster.app.data.api.InvoiceItemInput
import com.billmaster.app.viewmodel.MainViewModel
import java.time.LocalDate

@Composable
fun BusinessSelectScreen(viewModel: MainViewModel, onSelected: () -> Unit) {
    val state by viewModel.state.collectAsState()
    var showCreate by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var stateStr by remember { mutableStateOf("") }
    var gstin by remember { mutableStateOf("") }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Text("Select Business", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(12.dp))
        LazyColumn(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.businesses) { biz ->
                Card(Modifier.fillMaxWidth().clickable {
                    viewModel.selectBusiness(biz)
                    onSelected()
                }) {
                    Column(Modifier.padding(16.dp)) {
                        Text(biz.name, fontWeight = FontWeight.Bold)
                        Text("Role: ${biz.role ?: "owner"} | State: ${biz.state ?: "N/A"}", style = MaterialTheme.typography.bodySmall)
                    }
                }
            }
        }
        Button(onClick = { showCreate = true }, modifier = Modifier.fillMaxWidth()) {
            Text("+ Create New Business")
        }
    }

    if (showCreate) {
        AlertDialog(
            onDismissRequest = { showCreate = false },
            title = { Text("New Business") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Business Name") })
                    OutlinedTextField(value = stateStr, onValueChange = { stateStr = it }, label = { Text("State") })
                    OutlinedTextField(value = gstin, onValueChange = { gstin = it }, label = { Text("GSTIN (Optional)") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    viewModel.createBusiness(name, stateStr.ifBlank { null }, gstin.ifBlank { null }, null) {
                        showCreate = false
                        onSelected()
                    }
                }) { Text("Create") }
            },
            dismissButton = { TextButton(onClick = { showCreate = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun DashboardScreen(viewModel: MainViewModel, onNavigate: (String) -> Unit) {
    val state by viewModel.state.collectAsState()
    val d = state.dashboard
    LazyColumn(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item {
            Text("Welcome, ${state.activeBusiness?.name ?: "Business"}", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        }
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                KpiCard("Today Sales", "₹${d?.todaySales ?: "0.00"}", Modifier.weight(1f))
                KpiCard("Monthly Sales", "₹${d?.monthlySales ?: "0.00"}", Modifier.weight(1f))
            }
        }
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                KpiCard("Pending", "₹${d?.pendingPayments ?: "0.00"}", Modifier.weight(1f))
                KpiCard("Low Stock", "${d?.lowStockCount ?: 0} items", Modifier.weight(1f))
            }
        }
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Button(onClick = { onNavigate("create_invoice") }, modifier = Modifier.weight(1f)) { Text("+ New Invoice") }
                OutlinedButton(onClick = { onNavigate("reports") }, modifier = Modifier.weight(1f)) { Text("Reports") }
            }
        }
        item { Text("Recent Invoices", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold) }
        items(d?.recentTransactions ?: emptyList()) { inv ->
            Card(Modifier.fillMaxWidth()) {
                Row(Modifier.padding(12.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                    Column {
                        Text(inv.invoiceNumber, fontWeight = FontWeight.Bold)
                        Text("${inv.customerName ?: ""} • ${inv.invoiceDate}", style = MaterialTheme.typography.bodySmall)
                    }
                    Column {
                        Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold)
                        Text(inv.paymentStatus.uppercase(), style = MaterialTheme.typography.labelSmall)
                    }
                }
            }
        }
    }
}

@Composable
fun KpiCard(title: String, value: String, modifier: Modifier = Modifier) {
    Card(modifier) {
        Column(Modifier.padding(14.dp)) {
            Text(title, style = MaterialTheme.typography.labelSmall)
            Spacer(Modifier.height(4.dp))
            Text(value, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        }
    }
}

@Composable
fun CreateInvoiceScreen(viewModel: MainViewModel, onDone: () -> Unit) {
    val state by viewModel.state.collectAsState()
    var selectedCustomerId by remember { mutableStateOf(state.customers.firstOrNull()?.id ?: 0L) }
    var itemName by remember { mutableStateOf("") }
    var qty by remember { mutableStateOf("1") }
    var rate by remember { mutableStateOf("0") }
    var gst by remember { mutableStateOf("18") }
    var paid by remember { mutableStateOf("0") }

    Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text("Create GST Invoice", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        if (state.customers.isEmpty()) {
            Text("Add a customer first in the Customers tab.")
        } else {
            Text("Customer: ${state.customers.firstOrNull { it.id == selectedCustomerId }?.name ?: state.customers.first().name}")
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                state.customers.take(4).forEach { c ->
                    FilterChip(selected = selectedCustomerId == c.id, onClick = { selectedCustomerId = c.id }, label = { Text(c.name) })
                }
            }
            OutlinedTextField(value = itemName, onValueChange = { itemName = it }, label = { Text("Item Name") }, modifier = Modifier.fillMaxWidth())
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = qty, onValueChange = { qty = it }, label = { Text("Qty") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = rate, onValueChange = { rate = it }, label = { Text("Rate") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = gst, onValueChange = { gst = it }, label = { Text("GST %") }, modifier = Modifier.weight(1f))
            }
            OutlinedTextField(value = paid, onValueChange = { paid = it }, label = { Text("Amount Paid") }, modifier = Modifier.fillMaxWidth())
            Button(
                onClick = {
                    val cid = if (selectedCustomerId > 0) selectedCustomerId else state.customers.first().id
                    viewModel.createInvoice(
                        cid,
                        "gst_invoice",
                        LocalDate.now().toString(),
                        paid.toDoubleOrNull() ?: 0.0,
                        listOf(InvoiceItemInput(null, itemName, qty.toDoubleOrNull() ?: 1.0, rate.toDoubleOrNull() ?: 0.0, gst.toDoubleOrNull() ?: 0.0)),
                        onDone
                    )
                },
                enabled = itemName.isNotBlank(),
                modifier = Modifier.fillMaxWidth()
            ) { Text("Save Invoice") }
        }
    }
}

@Composable
fun InvoiceHistoryScreen(viewModel: MainViewModel, onCreateNew: () -> Unit) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text("Invoices", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Button(onClick = onCreateNew) { Text("+ Create") }
        }
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.invoices) { inv ->
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text(inv.invoiceNumber, fontWeight = FontWeight.Bold)
                            Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold)
                        }
                        Text("${inv.customerName ?: ""} • ${inv.invoiceDate} • ${inv.paymentStatus}", style = MaterialTheme.typography.bodySmall)
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, false) }) { Text("Share PDF") }
                            OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, true) }) { Text("Print PDF") }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun CustomerListScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var showAdd by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var stateStr by remember { mutableStateOf("") }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text("Customers", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Button(onClick = { showAdd = true }) { Text("+ Add") }
        }
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.customers) { c ->
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp)) {
                        Text(c.name, fontWeight = FontWeight.Bold)
                        Text("Ph: ${c.phone ?: "-"} | Sales: ₹${c.totalSales ?: "0.00"} | Due: ₹${c.outstandingBalance ?: "0.00"}", style = MaterialTheme.typography.bodySmall)
                    }
                }
            }
        }
    }
    if (showAdd) {
        AlertDialog(
            onDismissRequest = { showAdd = false },
            title = { Text("Add Customer") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Name") })
                    OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Phone") })
                    OutlinedTextField(value = stateStr, onValueChange = { stateStr = it }, label = { Text("State") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    viewModel.createCustomer(name, phone.ifBlank { null }, stateStr.ifBlank { null }, null)
                    showAdd = false; name = ""; phone = ""; stateStr = ""
                }) { Text("Save") }
            },
            dismissButton = { TextButton(onClick = { showAdd = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun ProductListScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var showAdd by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var price by remember { mutableStateOf("") }
    var stock by remember { mutableStateOf("0") }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text("Products", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Button(onClick = { showAdd = true }) { Text("+ Add") }
        }
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.products) { p ->
                Card(Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(12.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Column {
                            Text(p.name, fontWeight = FontWeight.Bold)
                            Text("SKU: ${p.sku ?: "-"} • GST: ${p.gstRate}%", style = MaterialTheme.typography.bodySmall)
                        }
                        Column {
                            Text("₹${p.sellingPrice}", fontWeight = FontWeight.Bold)
                            Text("Stock: ${p.currentStock} ${p.unit}", style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
            }
        }
    }
    if (showAdd) {
        AlertDialog(
            onDismissRequest = { showAdd = false },
            title = { Text("Add Product") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Product Name") })
                    OutlinedTextField(value = price, onValueChange = { price = it }, label = { Text("Selling Price") })
                    OutlinedTextField(value = stock, onValueChange = { stock = it }, label = { Text("Opening Stock") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    viewModel.createProduct(name, null, price.toDoubleOrNull() ?: 0.0, 0.0, 18.0, stock.toDoubleOrNull() ?: 0.0)
                    showAdd = false; name = ""; price = ""; stock = "0"
                }) { Text("Save") }
            },
            dismissButton = { TextButton(onClick = { showAdd = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun InventoryScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Text("Inventory Management", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.products) { p ->
                Card(Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(12.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Column {
                            Text(p.name, fontWeight = FontWeight.Bold)
                            Text("Current: ${p.currentStock} ${p.unit}", style = MaterialTheme.typography.bodySmall)
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedButton(onClick = { viewModel.adjustStock(p.id, "adjustment_in", 1.0, "Quick +1") }) { Text("+1") }
                            OutlinedButton(onClick = { viewModel.adjustStock(p.id, "adjustment_out", 1.0, "Quick -1") }) { Text("-1") }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun ExpensesScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var showAdd by remember { mutableStateOf(false) }
    var title by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text("Expenses", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Button(onClick = { showAdd = true }) { Text("+ Add") }
        }
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.expenses) { e ->
                Card(Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(12.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Column {
                            Text(e.title, fontWeight = FontWeight.Bold)
                            Text("${e.expenseDate} • ${e.paymentMethod}", style = MaterialTheme.typography.bodySmall)
                        }
                        Text("₹${e.amount}", fontWeight = FontWeight.Bold)
                    }
                }
            }
        }
    }
    if (showAdd) {
        AlertDialog(
            onDismissRequest = { showAdd = false },
            title = { Text("Add Expense") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = title, onValueChange = { title = it }, label = { Text("Title") })
                    OutlinedTextField(value = amount, onValueChange = { amount = it }, label = { Text("Amount") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    viewModel.createExpense(title, amount.toDoubleOrNull() ?: 0.0, LocalDate.now().toString(), "cash")
                    showAdd = false; title = ""; amount = ""
                }) { Text("Save") }
            },
            dismissButton = { TextButton(onClick = { showAdd = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun ReportsScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    val pnl = state.pnlReport
    Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text("Profit & Loss Summary", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Card(Modifier.fillMaxWidth()) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text("Gross Sales: ₹${pnl?.grossSales ?: "0.00"}")
                Text("Tax Collected: ₹${pnl?.taxCollected ?: "0.00"}")
                Text("Net Sales (Excl. Tax): ₹${pnl?.netSales ?: "0.00"}", fontWeight = FontWeight.Bold)
                Text("Net Purchases: ₹${pnl?.netPurchases ?: "0.00"}")
                Text("Total Expenses: ₹${pnl?.totalExpenses ?: "0.00"}")
                HorizontalDivider()
                Text("Actual Net Profit: ₹${pnl?.actualNetProfit ?: "0.00"}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }
        }
    }
}

@Composable
fun SettingsScreen(viewModel: MainViewModel, onSwitchBusiness: () -> Unit, onSubscription: () -> Unit, onLogout: () -> Unit) {
    val state by viewModel.state.collectAsState()
    Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        Text("Settings", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Card(Modifier.fillMaxWidth()) {
            Column(Modifier.padding(16.dp)) {
                Text("Active Business: ${state.activeBusiness?.name ?: "None"}", fontWeight = FontWeight.Bold)
                Text("Logged in as: ${state.user?.email ?: ""}", style = MaterialTheme.typography.bodySmall)
            }
        }
        Button(onClick = onSwitchBusiness, modifier = Modifier.fillMaxWidth()) { Text("Switch Business") }
        OutlinedButton(onClick = onSubscription, modifier = Modifier.fillMaxWidth()) { Text("Subscription & Plans") }
        OutlinedButton(onClick = { viewModel.logout(onLogout) }, modifier = Modifier.fillMaxWidth()) { Text("Sign Out") }
    }
}

@Composable
fun SubscriptionScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var ref by remember { mutableStateOf("") }
    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Text("Subscription Plans", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        Text("Current Plan: ${state.activePlan?.name ?: "Free"}", style = MaterialTheme.typography.bodyMedium)
        Spacer(Modifier.height(10.dp))
        OutlinedTextField(value = ref, onValueChange = { ref = it }, label = { Text("UPI/Bank Payment Reference (for upgrade)") }, modifier = Modifier.fillMaxWidth())
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(state.plans) { plan ->
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(14.dp)) {
                        Text("${plan.name} — ₹${plan.priceMonthly}/mo", fontWeight = FontWeight.Bold)
                        Text("Businesses: ${plan.maxBusinesses} | Invoices/mo: ${plan.maxInvoicesPerMonth} | Products: ${plan.maxProducts}", style = MaterialTheme.typography.bodySmall)
                        if (plan.slug != "free") {
                            Spacer(Modifier.height(6.dp))
                            Button(onClick = { viewModel.requestUpgrade(plan.id, "monthly", ref.ifBlank { "UPI-PENDING" }) }) {
                                Text("Request Upgrade")
                            }
                        }
                    }
                }
            }
        }
    }
}
