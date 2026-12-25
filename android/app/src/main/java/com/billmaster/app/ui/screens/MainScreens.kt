package com.billmaster.app.ui.screens

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.provider.ContactsContract
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import com.billmaster.app.data.api.ContactImportItem
import com.billmaster.app.data.api.CreatedInvoiceResponseDto
import com.billmaster.app.data.api.CustomerDto
import com.billmaster.app.data.api.InvoiceItemInput
import com.billmaster.app.data.api.InvoiceSummaryDto
import com.billmaster.app.data.api.PaymentSplitInput
import com.billmaster.app.ui.components.AdBanner
import com.billmaster.app.viewmodel.MainViewModel
import java.time.LocalDate
import kotlin.math.roundToInt

private fun round2(value: Double): Double = (value * 100.0).roundToInt() / 100.0
private fun fmt2(value: Double): String = String.format("%.2f", round2(value))

private fun normalizePhoneDigits(raw: String?): String {
    val digits = raw?.filter { it.isDigit() } ?: ""
    return if (digits.length > 10) digits.takeLast(10) else digits
}

private data class PhoneContactEntry(
    val id: String,
    val name: String,
    val phone: String,
    val selected: Boolean = false
)

private fun readAllPhoneContacts(context: Context): List<PhoneContactEntry> {
    val result = mutableListOf<PhoneContactEntry>()
    val seenPhones = mutableSetOf<String>()
    val resolver = context.contentResolver
    resolver.query(
        ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
        arrayOf(
            ContactsContract.CommonDataKinds.Phone._ID,
            ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME,
            ContactsContract.CommonDataKinds.Phone.NUMBER
        ),
        null,
        null,
        "${ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME} ASC"
    )?.use { cursor ->
        val idIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone._ID)
        val nameIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME)
        val numIdx = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.NUMBER)
        while (cursor.moveToNext()) {
            val id = if (idIdx >= 0) cursor.getString(idIdx) ?: "" else ""
            val name = if (nameIdx >= 0) (cursor.getString(nameIdx) ?: "").trim() else ""
            val phone = if (numIdx >= 0) (cursor.getString(numIdx) ?: "").trim() else ""
            val norm = normalizePhoneDigits(phone)
            if (name.isNotBlank() && norm.length >= 7 && seenPhones.add(norm)) {
                result.add(PhoneContactEntry(id = id.ifBlank { norm }, name = name, phone = phone))
            }
        }
    }
    return result
}

@Composable
fun BusinessSelectScreen(viewModel: MainViewModel, onSelected: () -> Unit) {
    val state by viewModel.state.collectAsState()
    var showCreate by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var stateStr by remember { mutableStateOf("") }
    var gstRegistered by remember { mutableStateOf(false) }
    var gstin by remember { mutableStateOf("") }
    var invoicePrefix by remember { mutableStateOf("BM") }
    var startingInvoiceNum by remember { mutableStateOf("1") }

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
                        Text(
                            "Role: ${biz.role ?: "owner"} | State: ${biz.state ?: "N/A"} | ${if (biz.gstRegistered) "GST" else "Non-GST"}",
                            style = MaterialTheme.typography.bodySmall
                        )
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
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Business Name *") })
                    OutlinedTextField(value = stateStr, onValueChange = { stateStr = it }, label = { Text("State") })
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Text("GST Registered: ${if (gstRegistered) "YES" else "NO"}", fontWeight = FontWeight.SemiBold)
                        Switch(checked = gstRegistered, onCheckedChange = { gstRegistered = it })
                    }
                    if (gstRegistered) {
                        OutlinedTextField(value = gstin, onValueChange = { gstin = it.uppercase() }, label = { Text("GSTIN *") })
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = invoicePrefix,
                            onValueChange = { invoicePrefix = it.uppercase() },
                            label = { Text("Prefix") },
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = startingInvoiceNum,
                            onValueChange = { startingInvoiceNum = it.filter { ch -> ch.isDigit() } },
                            label = { Text("Start #") },
                            modifier = Modifier.weight(1f)
                        )
                    }
                }
            },
            confirmButton = {
                Button(
                    enabled = name.isNotBlank() && (!gstRegistered || gstin.isNotBlank()),
                    onClick = {
                        viewModel.createBusiness(
                            name = name,
                            stateStr = stateStr.ifBlank { null },
                            gstRegistered = gstRegistered,
                            gstin = if (gstRegistered) gstin.ifBlank { null } else null,
                            phone = null,
                            invoicePrefix = invoicePrefix.ifBlank { "BM" },
                            startingInvoiceNumber = startingInvoiceNum.toIntOrNull() ?: 1
                        ) {
                            showCreate = false
                            onSelected()
                        }
                    }
                ) { Text("Create") }
            },
            dismissButton = { TextButton(onClick = { showCreate = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun DashboardScreen(viewModel: MainViewModel, onNavigate: (String) -> Unit) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    val d = state.dashboard
    var payTarget by remember { mutableStateOf<InvoiceSummaryDto?>(null) }
    var payAmt by remember { mutableStateOf("") }

    Box(Modifier.fillMaxSize()) {
        LazyColumn(
            Modifier.fillMaxSize().padding(horizontal = 16.dp),
            contentPadding = PaddingValues(top = 12.dp, bottom = 84.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            item {
                Text(
                    state.activeBusiness?.name ?: "BILL MASTER",
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold
                )
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Card(
                        modifier = Modifier.weight(1f).clickable { onNavigate("customers") },
                        colors = CardDefaults.cardColors(containerColor = Color(0xFFE8F7EE))
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Text("₹${d?.pendingPayments ?: "0.00"}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                            Text("To Collect ↓", style = MaterialTheme.typography.labelMedium, color = Color(0xFF15803D), fontWeight = FontWeight.SemiBold)
                        }
                    }
                    Card(
                        modifier = Modifier.weight(1f).clickable { onNavigate("reports") },
                        colors = CardDefaults.cardColors(containerColor = Color(0xFFEFF6FF))
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Text("₹${d?.totalSales ?: d?.monthlySales ?: "0.00"}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                            Text("Total Sales", style = MaterialTheme.typography.labelMedium, color = Color(0xFF2563EB), fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    KpiCard("Today Sales", "₹${d?.todaySales ?: "0.00"}", Modifier.weight(1f))
                    KpiCard("Payments Received", "₹${d?.paymentsReceived ?: "0.00"}", Modifier.weight(1f))
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    KpiCard("Overdue Bills", "${d?.overdueCount ?: 0}", Modifier.weight(1f))
                    KpiCard("Low Stock", "${d?.lowStockCount ?: 0} items", Modifier.weight(1f))
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    Text("Recent Transactions", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    TextButton(onClick = { onNavigate("invoices") }) { Text("VIEW ALL >") }
                }
            }
            items(d?.recentTransactions ?: emptyList()) { inv ->
                val isPaid = inv.paymentStatus == "paid"
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(14.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(inv.customerName ?: "Customer", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                                Text("${inv.invoiceNumber} • ${inv.invoiceDate}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                                Box(
                                    Modifier
                                        .background(
                                            color = if (isPaid) Color(0xFFDCFCE7) else Color(0xFFFEE2E2),
                                            shape = RoundedCornerShape(6.dp)
                                        )
                                        .padding(horizontal = 8.dp, vertical = 2.dp)
                                ) {
                                    Text(
                                        inv.paymentStatus.replaceFirstChar { it.uppercase() },
                                        style = MaterialTheme.typography.labelSmall,
                                        color = if (isPaid) Color(0xFF166534) else Color(0xFF991B1B)
                                    )
                                }
                            }
                        }
                        Spacer(Modifier.height(8.dp))
                        HorizontalDivider()
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            if (!isPaid && inv.customerId != null) {
                                TextButton(onClick = {
                                    payTarget = inv
                                    payAmt = inv.balanceDue ?: inv.grandTotal
                                }) {
                                    Text("₹↓ Record Manually")
                                }
                            } else {
                                Spacer(Modifier.width(1.dp))
                            }
                            TextButton(onClick = {
                                val bal = inv.balanceDue ?: "0.00"
                                val msg = "Hello ${inv.customerName ?: ""},\nYour bill ${inv.invoiceNumber} from ${state.activeBusiness?.name ?: "BILL MASTER"} is ₹${inv.grandTotal}. Balance Due: ₹$bal.\nThank you!"
                                viewModel.shareOnWhatsApp(context, inv.customerPhone, msg)
                            }) {
                                Text("WhatsApp Share", color = Color(0xFF16A34A), fontWeight = FontWeight.SemiBold)
                            }
                        }
                    }
                }
            }
            item {
                AdBanner(placement = "dashboard", adsConfig = state.adsConfig)
            }
        }

        Row(
            Modifier
                .align(Alignment.BottomCenter)
                .fillMaxWidth()
                .padding(horizontal = 16.dp, vertical = 12.dp),
            horizontalArrangement = Arrangement.spacedBy(10.dp)
        ) {
            Button(
                onClick = { onNavigate("invoices") },
                modifier = Modifier.weight(1f).height(48.dp),
                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF1E293B))
            ) {
                Text("Received Payment")
            }
            Button(
                onClick = { onNavigate("create_invoice") },
                modifier = Modifier.weight(1f).height(48.dp)
            ) {
                Text("+ Bill / Invoice")
            }
        }
    }

    payTarget?.let { inv ->
        AlertDialog(
            onDismissRequest = { payTarget = null },
            title = { Text("Record Payment (${inv.invoiceNumber})") },
            text = {
                OutlinedTextField(
                    value = payAmt,
                    onValueChange = { payAmt = it },
                    label = { Text("Amount Received (₹)") },
                    modifier = Modifier.fillMaxWidth()
                )
            },
            confirmButton = {
                Button(onClick = {
                    val amt = payAmt.toDoubleOrNull() ?: 0.0
                    if (amt > 0 && inv.customerId != null) {
                        viewModel.recordPayment(inv.customerId, inv.id, amt)
                    }
                    payTarget = null
                }) { Text("Save Payment") }
            },
            dismissButton = { TextButton(onClick = { payTarget = null }) { Text("Cancel") } }
        )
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

private data class DraftInvoiceRow(
    val productId: Long? = null,
    val name: String = "",
    val qty: String = "1",
    val rate: String = "0",
    val gstRate: String = "0"
)

@Composable
fun CreateInvoiceScreen(
    viewModel: MainViewModel,
    preselectedCustomerId: Long? = null,
    onDone: () -> Unit
) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    val bizGstRegistered = state.activeBusiness?.gstRegistered == true

    var savedResult by remember { mutableStateOf<CreatedInvoiceResponseDto?>(null) }
    var selectedCustomerId by remember(preselectedCustomerId, state.customers) {
        mutableStateOf(preselectedCustomerId ?: state.customers.firstOrNull()?.id ?: 0L)
    }
    var isWalkIn by remember { mutableStateOf(false) }
    var customerSearch by remember { mutableStateOf("") }
    var showNewCustomerDialog by remember { mutableStateOf(false) }

    var isGst by remember(bizGstRegistered) { mutableStateOf(bizGstRegistered) }
    var discountStr by remember { mutableStateOf("0") }
    var paidStr by remember { mutableStateOf("0") }
    var paymentMethod by remember { mutableStateOf("cash") }
    var splitCashStr by remember { mutableStateOf("0") }
    var splitUpiStr by remember { mutableStateOf("0") }
    var showProductPicker by remember { mutableStateOf(false) }
    var productSearch by remember { mutableStateOf("") }

    val rows = remember { mutableStateListOf<DraftInvoiceRow>() }

    val activeGst = bizGstRegistered && isGst

    // Post-Save Screen (with Visual Invoice Preview Card matching screenshot)
    savedResult?.let { saved ->
        val inv = saved.invoice
        val custName = saved.customer?.name ?: inv.customerName ?: "Customer"
        val custPhone = saved.customer?.phone ?: inv.customerPhone
        val bal = inv.balanceDue ?: "0.00"
        val isPaid = inv.paymentStatus == "paid"
        val msg = "Hello $custName,\nHere is your bill ${inv.invoiceNumber} from ${state.activeBusiness?.name ?: "BILL MASTER"}.\nTotal: ₹${inv.grandTotal}\nBalance Due: ₹$bal\nThank you!"

        LazyColumn(
            Modifier.fillMaxSize().padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            item {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                    Column {
                        Text("Sales Invoice Created", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                        Text("#${inv.invoiceNumber}", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                    Icon(Icons.Default.CheckCircle, contentDescription = null, tint = Color(0xFF16A34A), modifier = Modifier.size(32.dp))
                }
            }

            // Visual Bill Preview Card
            item {
                Card(
                    Modifier.fillMaxWidth(),
                    colors = CardDefaults.cardColors(containerColor = Color.White),
                    elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                ) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text(state.activeBusiness?.name ?: "BILL MASTER", fontWeight = FontWeight.ExtraBold, color = Color(0xFF0F172A), style = MaterialTheme.typography.titleMedium)
                        state.activeBusiness?.address?.let {
                            Text(it, style = MaterialTheme.typography.bodySmall, color = Color(0xFF475569))
                        }
                        if (bizGstRegistered && !state.activeBusiness?.gstin.isNullOrBlank()) {
                            Text("GSTIN: ${state.activeBusiness?.gstin}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF475569))
                        }
                        HorizontalDivider(color = Color(0xFFD97706), thickness = 2.dp)
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Invoice No.: ${inv.invoiceNumber}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF0F172A))
                            Text("Date: ${inv.invoiceDate}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF0F172A))
                        }
                        Text("BILL TO:", style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.Bold, color = Color(0xFF64748B))
                        Text(custName, fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                        if (!custPhone.isNullOrBlank()) {
                            Text("Mobile: $custPhone", style = MaterialTheme.typography.bodySmall, color = Color(0xFF475569))
                        }
                        HorizontalDivider()
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Total Amount", color = Color(0xFF0F172A))
                            Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Received Amount", color = Color(0xFF475569))
                            Text("₹${inv.amountPaid ?: "0.00"}", color = Color(0xFF16A34A), fontWeight = FontWeight.SemiBold)
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Balance Due", fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                            Text("₹$bal", fontWeight = FontWeight.Bold, color = if ((bal.toDoubleOrNull() ?: 0.0) > 0) Color(0xFFDC2626) else Color(0xFF16A34A))
                        }
                    }
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    Column {
                        Text(custName, fontWeight = FontWeight.Bold)
                        Text(custPhone ?: "", style = MaterialTheme.typography.bodySmall)
                    }
                    Column(horizontalAlignment = Alignment.End) {
                        Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold)
                        Text(if (isPaid) "Paid" else "Unpaid", color = if (isPaid) Color(0xFF16A34A) else Color(0xFFDC2626), style = MaterialTheme.typography.labelMedium)
                    }
                }
            }

            item {
                Button(
                    onClick = { viewModel.shareInvoicePdfOnWhatsApp(context, inv.id, inv.invoiceNumber, custPhone, msg) },
                    modifier = Modifier.fillMaxWidth().height(48.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF16A34A))
                ) {
                    Text("Share on WhatsApp (PDF)")
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceEvenly) {
                    OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, true) }) {
                        Text("Print")
                    }
                    OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, false) }) {
                        Text("Download")
                    }
                    OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, false) }) {
                        Text("Share")
                    }
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedButton(
                        onClick = {
                            savedResult = null
                            rows.clear()
                            discountStr = "0"
                            paidStr = "0"
                            paymentMethod = "cash"
                            splitCashStr = "0"
                            splitUpiStr = "0"
                        },
                        modifier = Modifier.weight(1f).height(48.dp)
                    ) { Text("+ New Bill") }
                    Button(
                        onClick = onDone,
                        modifier = Modifier.weight(1f).height(48.dp)
                    ) { Text("Done") }
                }
            }
        }
        return
    }

    val subtotal = rows.sumOf { row ->
        val q = row.qty.toDoubleOrNull() ?: 0.0
        val r = row.rate.toDoubleOrNull() ?: 0.0
        round2(q * r)
    }
    val taxTotal = if (activeGst) {
        rows.sumOf { row ->
            val q = row.qty.toDoubleOrNull() ?: 0.0
            val r = row.rate.toDoubleOrNull() ?: 0.0
            val g = row.gstRate.toDoubleOrNull() ?: 0.0
            round2((round2(q * r) * g) / 100.0)
        }
    } else 0.0
    val discount = (discountStr.toDoubleOrNull() ?: 0.0).coerceIn(0.0, subtotal)
    val grandTotal = round2((subtotal - discount) + taxTotal)
    val splitCash = (splitCashStr.toDoubleOrNull() ?: 0.0).coerceAtLeast(0.0)
    val splitUpi = (splitUpiStr.toDoubleOrNull() ?: 0.0).coerceAtLeast(0.0)
    val amountPaid = if (paymentMethod == "split") {
        round2(splitCash + splitUpi).coerceIn(0.0, grandTotal)
    } else {
        (paidStr.toDoubleOrNull() ?: 0.0).coerceIn(0.0, grandTotal)
    }
    val balanceDue = round2(grandTotal - amountPaid)

    // Full-screen Add Items Picker (matching Screenshot 4 & 5: ADD + -> - 1 + stepper -> Generate Bill)
    if (showProductPicker) {
        val filteredProducts = state.products.filter {
            productSearch.isBlank() ||
                it.name.contains(productSearch, ignoreCase = true) ||
                (it.sku?.contains(productSearch, ignoreCase = true) == true) ||
                (it.barcode?.contains(productSearch, ignoreCase = true) == true) ||
                (it.imeiSerial?.contains(productSearch, ignoreCase = true) == true)
        }
        Box(Modifier.fillMaxSize()) {
            Column(Modifier.fillMaxSize().padding(16.dp)) {
                Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    IconButton(onClick = { showProductPicker = false }) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Back")
                    }
                    OutlinedTextField(
                        value = productSearch,
                        onValueChange = { productSearch = it },
                        placeholder = { Text("Search name, SKU, barcode, IMEI...") },
                        modifier = Modifier.weight(1f),
                        singleLine = true
                    )
                }
                Spacer(Modifier.height(10.dp))
                LazyColumn(
                    contentPadding = PaddingValues(bottom = 84.dp),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    if (filteredProducts.isEmpty()) {
                        item { Text("No items found. Add items in the Items tab or use + Custom Item.") }
                    } else {
                        items(filteredProducts) { p ->
                            val existingIdx = rows.indexOfFirst { it.productId == p.id }
                            val currentQty = if (existingIdx >= 0) (rows[existingIdx].qty.toDoubleOrNull() ?: 0.0) else 0.0
                            val avatarChar = p.name.firstOrNull()?.uppercaseChar()?.toString() ?: "I"
                            val isService = p.itemType == "service"

                            Card(Modifier.fillMaxWidth()) {
                                Row(
                                    Modifier.padding(12.dp).fillMaxWidth(),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                                        Box(
                                            Modifier.size(40.dp).background(Color(0xFFE0E7FF), RoundedCornerShape(8.dp)),
                                            contentAlignment = Alignment.Center
                                        ) {
                                            Text(avatarChar, fontWeight = FontWeight.Bold, color = Color(0xFF3730A3))
                                        }
                                        Spacer(Modifier.width(10.dp))
                                        Column {
                                            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                                Text(p.name, fontWeight = FontWeight.Bold)
                                                if (isService) {
                                                    Box(
                                                        Modifier
                                                            .background(Color(0xFFDBEAFE), RoundedCornerShape(4.dp))
                                                            .padding(horizontal = 6.dp, vertical = 1.dp)
                                                    ) {
                                                        Text("Service", style = MaterialTheme.typography.labelSmall, color = Color(0xFF1D4ED8))
                                                    }
                                                }
                                            }
                                            Text(
                                                if (isService) "₹${p.sellingPrice}/${p.unit} • Service" else "₹${p.sellingPrice}/${p.unit} • Stock: ${p.currentStock}",
                                                style = MaterialTheme.typography.bodySmall
                                            )
                                        }
                                    }
                                    if (currentQty <= 0) {
                                        OutlinedButton(onClick = {
                                            rows.add(
                                                DraftInvoiceRow(
                                                    productId = p.id,
                                                    name = p.name,
                                                    qty = "1",
                                                    rate = p.sellingPrice,
                                                    gstRate = if (activeGst) p.gstRate else "0"
                                                )
                                            )
                                        }) { Text("ADD +") }
                                    } else {
                                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                                            OutlinedButton(
                                                onClick = {
                                                    val nextQ = currentQty - 1.0
                                                    if (nextQ <= 0) {
                                                        rows.removeAt(existingIdx)
                                                    } else {
                                                        rows[existingIdx] = rows[existingIdx].copy(qty = nextQ.toInt().toString())
                                                    }
                                                },
                                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 4.dp)
                                            ) { Text("-") }
                                            Text("${currentQty.toInt()}", fontWeight = FontWeight.Bold, modifier = Modifier.padding(horizontal = 6.dp))
                                            OutlinedButton(
                                                onClick = {
                                                    val nextQ = currentQty + 1.0
                                                    rows[existingIdx] = rows[existingIdx].copy(qty = nextQ.toInt().toString())
                                                },
                                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 4.dp)
                                            ) { Text("+") }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            // Bottom sticky summary bar inside Add Items
            Surface(
                Modifier.align(Alignment.BottomCenter).fillMaxWidth(),
                tonalElevation = 4.dp,
                shadowElevation = 8.dp
            ) {
                Row(
                    Modifier.padding(14.dp).fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Column {
                        Text("${rows.size} item(s)", style = MaterialTheme.typography.bodySmall)
                        Text("₹${fmt2(grandTotal)}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    }
                    Button(onClick = { showProductPicker = false }) {
                        Text("Done (${rows.size})")
                    }
                }
            }
        }
        return
    }

    val filteredCustomers = state.customers.filter {
        customerSearch.isBlank() ||
            it.name.contains(customerSearch, ignoreCase = true) ||
            (it.phone?.contains(customerSearch, ignoreCase = true) == true)
    }

    LazyColumn(
        Modifier.fillMaxSize().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Column {
                    Text("Create Bill / Invoice", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                    Text("${LocalDate.now()} • Auto Invoice #", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                if (bizGstRegistered) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(if (isGst) "GST" else "Non-GST", style = MaterialTheme.typography.labelLarge)
                        Spacer(Modifier.width(6.dp))
                        Switch(checked = isGst, onCheckedChange = { isGst = it })
                    }
                }
            }
        }

        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text("PARTY NAME *", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold)
                TextButton(onClick = { showNewCustomerDialog = true }) {
                    Text("+ New Customer")
                }
            }
            OutlinedTextField(
                value = customerSearch,
                onValueChange = { customerSearch = it },
                placeholder = { Text("Search customer name or phone...") },
                modifier = Modifier.fillMaxWidth(),
                singleLine = true
            )
            Spacer(Modifier.height(6.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(
                    selected = isWalkIn,
                    onClick = {
                        viewModel.selectWalkInCustomer { cust ->
                            selectedCustomerId = cust.id
                            isWalkIn = true
                        }
                    },
                    label = { Text("Walk-in") }
                )
                filteredCustomers.forEach { c ->
                    val active = !isWalkIn && (if (selectedCustomerId > 0) selectedCustomerId else state.customers.firstOrNull()?.id ?: 0L) == c.id
                    FilterChip(
                        selected = active,
                        onClick = {
                            selectedCustomerId = c.id
                            isWalkIn = false
                        },
                        label = { Text(c.name) }
                    )
                }
            }
            if (state.customers.isEmpty() && !isWalkIn) {
                Spacer(Modifier.height(4.dp))
                Text("Tap Walk-in above or + New Customer.", style = MaterialTheme.typography.bodySmall)
            }
        }

        if (state.customers.isNotEmpty() || selectedCustomerId > 0L) {
            item {
                Text("ITEMS", style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold)
                Spacer(Modifier.height(6.dp))
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Button(onClick = { showProductPicker = true }, modifier = Modifier.weight(1f)) {
                        Text("Add Items")
                    }
                    OutlinedButton(onClick = { rows.add(DraftInvoiceRow(gstRate = if (activeGst) "18" else "0")) }, modifier = Modifier.weight(1f)) {
                        Text("+ Custom Item")
                    }
                }
            }

            itemsIndexed(rows) { idx, row ->
                val q = row.qty.toDoubleOrNull() ?: 0.0
                val r = row.rate.toDoubleOrNull() ?: 0.0
                val g = if (activeGst) (row.gstRate.toDoubleOrNull() ?: 0.0) else 0.0
                val lineBase = round2(q * r)
                val lineTax = round2((lineBase * g) / 100.0)
                val lineTotal = round2(lineBase + lineTax)

                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            Text(if (row.name.isNotBlank()) row.name else "Item #${idx + 1}", fontWeight = FontWeight.Bold)
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text("₹${fmt2(lineTotal)}", fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                                IconButton(onClick = { rows.removeAt(idx) }) {
                                    Icon(Icons.Default.Delete, contentDescription = "Remove")
                                }
                            }
                        }
                        if (row.productId == null) {
                            OutlinedTextField(
                                value = row.name,
                                onValueChange = { rows[idx] = row.copy(name = it) },
                                label = { Text("Item Name") },
                                modifier = Modifier.fillMaxWidth()
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(
                                value = row.qty,
                                onValueChange = { rows[idx] = row.copy(qty = it) },
                                label = { Text("Qty") },
                                modifier = Modifier.weight(1f)
                            )
                            OutlinedTextField(
                                value = row.rate,
                                onValueChange = { rows[idx] = row.copy(rate = it) },
                                label = { Text("Rate ₹") },
                                modifier = Modifier.weight(1f)
                            )
                            if (activeGst) {
                                OutlinedTextField(
                                    value = row.gstRate,
                                    onValueChange = { rows[idx] = row.copy(gstRate = it) },
                                    label = { Text("GST %") },
                                    modifier = Modifier.weight(1f)
                                )
                            }
                        }
                    }
                }
            }

            item {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    OutlinedTextField(
                        value = discountStr,
                        onValueChange = { discountStr = it },
                        label = { Text("Discount (₹)") },
                        modifier = Modifier.weight(1f)
                    )
                    if (paymentMethod != "split") {
                        OutlinedTextField(
                            value = paidStr,
                            onValueChange = { paidStr = it },
                            label = { Text("Amount Received (₹)") },
                            modifier = Modifier.weight(1f)
                        )
                    } else {
                        OutlinedTextField(
                            value = fmt2(amountPaid),
                            onValueChange = {},
                            readOnly = true,
                            label = { Text("Split Total (₹)") },
                            modifier = Modifier.weight(1f)
                        )
                    }
                    TextButton(onClick = {
                        if (paymentMethod == "split") {
                            splitCashStr = fmt2(grandTotal)
                            splitUpiStr = "0"
                        } else {
                            paidStr = fmt2(grandTotal)
                        }
                    }) {
                        Text("Full Paid")
                    }
                }
            }

            item {
                Text("Payment Method", style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
                Spacer(Modifier.height(4.dp))
                val methods = listOf("cash", "upi", "bank_transfer", "card", "cheque", "split")
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    methods.forEach { m ->
                        FilterChip(
                            selected = paymentMethod == m,
                            onClick = { paymentMethod = m },
                            label = { Text(m.replace("_", " ").uppercase()) }
                        )
                    }
                }
                if (paymentMethod == "split") {
                    Spacer(Modifier.height(8.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = splitCashStr,
                            onValueChange = { splitCashStr = it },
                            label = { Text("Cash ₹") },
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = splitUpiStr,
                            onValueChange = { splitUpiStr = it },
                            label = { Text("UPI ₹") },
                            modifier = Modifier.weight(1f)
                        )
                    }
                }
            }

            item {
                Card(
                    Modifier.fillMaxWidth(),
                    colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant)
                ) {
                    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Subtotal")
                            Text("₹${fmt2(subtotal)}")
                        }
                        if (discount > 0) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Discount")
                                Text("-₹${fmt2(discount)}")
                            }
                        }
                        if (activeGst) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("GST Tax")
                                Text("₹${fmt2(taxTotal)}")
                            }
                        }
                        HorizontalDivider(Modifier.padding(vertical = 4.dp))
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Total Amount (INR)", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                            Text("₹${fmt2(grandTotal)}", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                        }
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Balance Due", color = if (balanceDue > 0) Color(0xFFDC2626) else Color(0xFF16A34A), fontWeight = FontWeight.SemiBold)
                            Text("₹${fmt2(balanceDue)}", color = if (balanceDue > 0) Color(0xFFDC2626) else Color(0xFF16A34A), fontWeight = FontWeight.Bold)
                        }
                    }
                }
            }

            item {
                state.error?.let {
                    Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
                    Spacer(Modifier.height(6.dp))
                }
                val validItems = rows.filter { it.name.isNotBlank() && (it.qty.toDoubleOrNull() ?: 0.0) > 0 }
                Button(
                    onClick = {
                        val cid = if (selectedCustomerId > 0) selectedCustomerId else state.customers.first().id
                        val itemsPayload = validItems.map {
                            InvoiceItemInput(
                                productId = it.productId,
                                itemName = it.name.trim(),
                                quantity = it.qty.toDoubleOrNull() ?: 1.0,
                                rate = it.rate.toDoubleOrNull() ?: 0.0,
                                gstRate = if (activeGst) (it.gstRate.toDoubleOrNull() ?: 0.0) else 0.0
                            )
                        }
                        val splitsPayload = if (paymentMethod == "split") {
                            listOf(
                                PaymentSplitInput(method = "cash", amount = splitCash),
                                PaymentSplitInput(method = "upi", amount = splitUpi)
                            ).filter { it.amount > 0.0 }
                        } else null
                        viewModel.createInvoice(
                            customerId = cid,
                            type = if (activeGst) "gst_invoice" else "non_gst_invoice",
                            isGst = activeGst,
                            date = LocalDate.now().toString(),
                            discountType = "flat",
                            discountValue = discount,
                            paid = amountPaid,
                            paymentMethod = if (paymentMethod == "split") "cash" else paymentMethod,
                            items = itemsPayload,
                            walkIn = isWalkIn,
                            paymentSplits = splitsPayload
                        ) { created ->
                            if (created != null) {
                                savedResult = created
                            } else {
                                onDone()
                            }
                        }
                    },
                    enabled = !state.loading && validItems.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth().height(50.dp)
                ) {
                    Text(if (state.loading) "Generating..." else "Generate Bill (₹${fmt2(grandTotal)})")
                }
            }
        }
    }

    if (showNewCustomerDialog) {
        CustomerFormDialog(
            title = "New Customer",
            initialName = "",
            initialPhone = "",
            initialAddress = "",
            onDismiss = { showNewCustomerDialog = false },
            onSave = { n, p, a ->
                viewModel.createCustomer(n, p, a) { created ->
                    selectedCustomerId = created.id
                }
                showNewCustomerDialog = false
            }
        )
    }
}

@Composable
fun CustomerFormDialog(
    title: String,
    initialName: String,
    initialPhone: String,
    initialAddress: String,
    onDismiss: () -> Unit,
    onSave: (String, String, String) -> Unit
) {
    var name by remember { mutableStateOf(initialName) }
    var phone by remember { mutableStateOf(initialPhone) }
    var address by remember { mutableStateOf(initialAddress) }
    val valid = name.isNotBlank() && phone.filter { it.isDigit() }.length >= 7 && address.isNotBlank()

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Name *") }, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Phone Number *") }, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = address, onValueChange = { address = it }, label = { Text("Address *") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(enabled = valid, onClick = { onSave(name.trim(), phone.trim(), address.trim()) }) {
                Text("Save")
            }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )
}

@Composable
fun InvoiceHistoryScreen(viewModel: MainViewModel, onCreateNew: () -> Unit) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    var search by remember { mutableStateOf("") }

    val filtered = state.invoices.filter {
        search.isBlank() ||
            it.invoiceNumber.contains(search, ignoreCase = true) ||
            (it.customerName?.contains(search, ignoreCase = true) == true)
    }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
            Text("Bills & Invoices", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Button(onClick = onCreateNew) { Text("+ Create") }
        }
        Spacer(Modifier.height(8.dp))
        OutlinedTextField(
            value = search,
            onValueChange = { search = it },
            placeholder = { Text("Search invoice # or customer...") },
            modifier = Modifier.fillMaxWidth()
        )
        Spacer(Modifier.height(10.dp))
        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            items(filtered) { inv ->
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text(inv.invoiceNumber, fontWeight = FontWeight.Bold)
                            Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold)
                        }
                        Text("${inv.customerName ?: ""} • ${inv.invoiceDate} • ${inv.paymentStatus.uppercase()}", style = MaterialTheme.typography.bodySmall)
                        Spacer(Modifier.height(8.dp))
                        Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(
                                onClick = {
                                    val bal = inv.balanceDue ?: "0.00"
                                    val msg = "Hello ${inv.customerName ?: ""},\nInvoice: ${inv.invoiceNumber}\nDate: ${inv.invoiceDate}\nTotal: ₹${inv.grandTotal}\nBalance Due: ₹$bal\nFrom: ${state.activeBusiness?.name ?: "BILL MASTER"}"
                                    viewModel.shareInvoicePdfOnWhatsApp(context, inv.id, inv.invoiceNumber, inv.customerPhone, msg)
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF16A34A))
                            ) { Text("WhatsApp PDF") }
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
fun CustomerListScreen(viewModel: MainViewModel, onOpenCustomer: (Long) -> Unit) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    var search by remember { mutableStateOf("") }
    var onlyToCollect by remember { mutableStateOf(false) }
    var showAdd by remember { mutableStateOf(false) }
    var editTarget by remember { mutableStateOf<CustomerDto?>(null) }
    var deleteTarget by remember { mutableStateOf<CustomerDto?>(null) }

    var showContactsDialog by remember { mutableStateOf(false) }
    var phoneContacts by remember { mutableStateOf<List<PhoneContactEntry>>(emptyList()) }

    val existingPhones = remember(state.customers) {
        state.customers.mapNotNull { normalizePhoneDigits(it.phone).takeIf { p -> p.length >= 7 } }.toSet()
    }

    val permissionLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted) {
            phoneContacts = readAllPhoneContacts(context)
            showContactsDialog = true
        }
    }

    val filtered = state.customers.filter { c ->
        val matchesSearch = search.isBlank() ||
            c.name.contains(search, ignoreCase = true) ||
            (c.phone?.contains(search, ignoreCase = true) == true)
        val bal = c.outstandingBalance?.toDoubleOrNull() ?: 0.0
        matchesSearch && (!onlyToCollect || bal > 0.0)
    }

    Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize().padding(16.dp)) {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text("Customers", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                OutlinedButton(onClick = {
                    if (ContextCompat.checkSelfPermission(context, Manifest.permission.READ_CONTACTS) == PackageManager.PERMISSION_GRANTED) {
                        phoneContacts = readAllPhoneContacts(context)
                        showContactsDialog = true
                    } else {
                        permissionLauncher.launch(Manifest.permission.READ_CONTACTS)
                    }
                }) {
                    Icon(Icons.Default.Contacts, contentDescription = null)
                    Spacer(Modifier.width(4.dp))
                    Text("Import from Contacts")
                }
            }
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = search,
                onValueChange = { search = it },
                placeholder = { Text("Search name or phone...") },
                modifier = Modifier.fillMaxWidth()
            )
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = !onlyToCollect, onClick = { onlyToCollect = false }, label = { Text("All") })
                FilterChip(selected = onlyToCollect, onClick = { onlyToCollect = true }, label = { Text("To Collect") })
            }
            Spacer(Modifier.height(8.dp))
            LazyColumn(
                modifier = Modifier.weight(1f),
                contentPadding = PaddingValues(bottom = 72.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(filtered) { c ->
                    val bal = c.outstandingBalance?.toDoubleOrNull() ?: 0.0
                    Card(
                        modifier = Modifier.fillMaxWidth().clickable { onOpenCustomer(c.id) }
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(c.name, fontWeight = FontWeight.Bold)
                                    Text("${c.phone ?: "No phone"} • ${c.address ?: ""}", style = MaterialTheme.typography.bodySmall)
                                }
                                Column(horizontalAlignment = Alignment.End) {
                                    Text("₹${c.outstandingBalance ?: "0.00"}", fontWeight = FontWeight.Bold)
                                    Row {
                                        IconButton(onClick = { editTarget = c }) {
                                            Icon(Icons.Default.Edit, contentDescription = "Edit")
                                        }
                                        IconButton(onClick = { deleteTarget = c }) {
                                            Icon(Icons.Default.Delete, contentDescription = "Delete")
                                        }
                                    }
                                }
                            }
                            if (bal > 0) {
                                TextButton(onClick = {
                                    val msg = "Hello ${c.name},\nFriendly reminder from ${state.activeBusiness?.name ?: "BILL MASTER"}: Your pending balance is ₹${c.outstandingBalance}.\nThank you!"
                                    viewModel.shareOnWhatsApp(context, c.phone, msg)
                                }) {
                                    Text("Send Reminder", color = Color(0xFF16A34A))
                                }
                            }
                        }
                    }
                }
                item {
                    AdBanner(placement = "customers", adsConfig = state.adsConfig)
                }
            }
        }

        Button(
            onClick = { showAdd = true },
            modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp).height(48.dp)
        ) {
            Text("+ Add Customer")
        }
    }

    if (showAdd) {
        CustomerFormDialog(
            title = "Add Customer",
            initialName = "",
            initialPhone = "",
            initialAddress = "",
            onDismiss = { showAdd = false },
            onSave = { n, p, a ->
                viewModel.createCustomer(n, p, a)
                showAdd = false
            }
        )
    }

    editTarget?.let { c ->
        CustomerFormDialog(
            title = "Edit Customer",
            initialName = c.name,
            initialPhone = c.phone ?: "",
            initialAddress = c.address ?: "",
            onDismiss = { editTarget = null },
            onSave = { n, p, a ->
                viewModel.updateCustomer(c.id, n, p, a)
                editTarget = null
            }
        )
    }

    deleteTarget?.let { c ->
        AlertDialog(
            onDismissRequest = { deleteTarget = null },
            title = { Text("Delete Customer") },
            text = { Text("Delete ${c.name}? Customers with existing bills or payments cannot be deleted.") },
            confirmButton = {
                Button(
                    onClick = {
                        viewModel.deleteCustomer(c.id)
                        deleteTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error)
                ) { Text("Delete") }
            },
            dismissButton = { TextButton(onClick = { deleteTarget = null }) { Text("Cancel") } }
        )
    }

    if (showContactsDialog) {
        var contactQuery by remember { mutableStateOf("") }
        var contactsState by remember(phoneContacts) { mutableStateOf(phoneContacts) }
        var editingContactIdx by remember { mutableStateOf<Int?>(null) }

        val visibleContacts = contactsState.mapIndexed { index, entry -> index to entry }
            .filter { (_, entry) ->
                contactQuery.isBlank() ||
                    entry.name.contains(contactQuery, ignoreCase = true) ||
                    entry.phone.contains(contactQuery, ignoreCase = true)
            }
        val selectedContacts = contactsState.filter { it.selected }

        AlertDialog(
            onDismissRequest = { showContactsDialog = false },
            title = { Text("Import from Contacts (${selectedContacts.size} selected)") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        value = contactQuery,
                        onValueChange = { contactQuery = it },
                        placeholder = { Text("Search contacts...") },
                        modifier = Modifier.fillMaxWidth(),
                        singleLine = true
                    )
                    if (contactsState.isEmpty()) {
                        Text("No contacts with phone numbers found on this device.")
                    } else {
                        LazyColumn(Modifier.heightIn(max = 320.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            items(visibleContacts, key = { it.second.id }) { (origIdx, entry) ->
                                val isDuplicate = normalizePhoneDigits(entry.phone) in existingPhones
                                Card(Modifier.fillMaxWidth()) {
                                    Column(Modifier.padding(8.dp)) {
                                        Row(verticalAlignment = Alignment.CenterVertically) {
                                            Checkbox(
                                                checked = entry.selected,
                                                onCheckedChange = { checked ->
                                                    contactsState = contactsState.toMutableList().also {
                                                        it[origIdx] = entry.copy(selected = checked)
                                                    }
                                                }
                                            )
                                            Column(Modifier.weight(1f)) {
                                                Text(entry.name, fontWeight = FontWeight.Bold)
                                                Text(entry.phone, style = MaterialTheme.typography.bodySmall)
                                                if (isDuplicate) {
                                                    Text("Already exists (duplicate phone)", color = Color(0xFFD97706), style = MaterialTheme.typography.labelSmall)
                                                }
                                            }
                                            IconButton(onClick = {
                                                editingContactIdx = if (editingContactIdx == origIdx) null else origIdx
                                            }) {
                                                Icon(Icons.Default.Edit, contentDescription = "Edit contact")
                                            }
                                        }
                                        if (editingContactIdx == origIdx) {
                                            OutlinedTextField(
                                                value = entry.name,
                                                onValueChange = { v ->
                                                    contactsState = contactsState.toMutableList().also {
                                                        it[origIdx] = entry.copy(name = v)
                                                    }
                                                },
                                                label = { Text("Name") },
                                                modifier = Modifier.fillMaxWidth()
                                            )
                                            Spacer(Modifier.height(4.dp))
                                            OutlinedTextField(
                                                value = entry.phone,
                                                onValueChange = { v ->
                                                    contactsState = contactsState.toMutableList().also {
                                                        it[origIdx] = entry.copy(phone = v)
                                                    }
                                                },
                                                label = { Text("Phone") },
                                                modifier = Modifier.fillMaxWidth()
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = {
                Button(
                    enabled = selectedContacts.isNotEmpty() && !state.loading,
                    onClick = {
                        val payload = selectedContacts.map { ContactImportItem(name = it.name.trim(), phone = it.phone.trim(), address = "") }
                        viewModel.importContacts(payload) {
                            showContactsDialog = false
                        }
                    }
                ) { Text("Import (${selectedContacts.size})") }
            },
            dismissButton = { TextButton(onClick = { showContactsDialog = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun ProductListScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var search by remember { mutableStateOf("") }
    var lowStockOnly by remember { mutableStateOf(false) }
    var showAdd by remember { mutableStateOf(false) }
    var itemType by remember { mutableStateOf("product") }
    var name by remember { mutableStateOf("") }
    var price by remember { mutableStateOf("") }
    var buyPrice by remember { mutableStateOf("0") }
    var gst by remember { mutableStateOf("0") }
    var stock by remember { mutableStateOf("0") }
    var hsnSac by remember { mutableStateOf("") }
    var barcode by remember { mutableStateOf("") }
    var imeiSerial by remember { mutableStateOf("") }

    val filtered = state.products.filter { p ->
        val matches = search.isBlank() ||
            p.name.contains(search, ignoreCase = true) ||
            (p.sku?.contains(search, ignoreCase = true) == true) ||
            (p.barcode?.contains(search, ignoreCase = true) == true) ||
            (p.imeiSerial?.contains(search, ignoreCase = true) == true)
        val isLow = p.itemType != "service" &&
            (p.currentStock.toDoubleOrNull() ?: 0.0) <= (p.lowStockThreshold.toDoubleOrNull() ?: 5.0)
        matches && (!lowStockOnly || isLow)
    }

    Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize().padding(16.dp)) {
            Text("Items", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = search,
                onValueChange = { search = it },
                placeholder = { Text("Search name, SKU, barcode, IMEI...") },
                modifier = Modifier.fillMaxWidth()
            )
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = lowStockOnly, onClick = { lowStockOnly = !lowStockOnly }, label = { Text("Low Stock") })
            }
            Spacer(Modifier.height(8.dp))
            LazyColumn(
                modifier = Modifier.weight(1f),
                contentPadding = PaddingValues(bottom = 72.dp),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                items(filtered) { p ->
                    val isService = p.itemType == "service"
                    Card(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(14.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Column(Modifier.weight(1f)) {
                                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Text(p.name, fontWeight = FontWeight.Bold)
                                    if (isService) {
                                        Box(
                                            Modifier
                                                .background(Color(0xFFDBEAFE), RoundedCornerShape(4.dp))
                                                .padding(horizontal = 6.dp, vertical = 2.dp)
                                        ) {
                                            Text("Service", style = MaterialTheme.typography.labelSmall, color = Color(0xFF1D4ED8))
                                        }
                                    }
                                }
                                Spacer(Modifier.height(4.dp))
                                Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                                    Text("Sales: ₹${p.sellingPrice}", style = MaterialTheme.typography.bodySmall)
                                    if (!isService) {
                                        Text("Purchase: ₹${p.purchasePrice}", style = MaterialTheme.typography.bodySmall)
                                    }
                                }
                                val meta = listOfNotNull(
                                    p.hsnSac?.takeIf { it.isNotBlank() }?.let { "HSN/SAC: $it" },
                                    p.barcode?.takeIf { it.isNotBlank() }?.let { "Barcode: $it" },
                                    p.imeiSerial?.takeIf { it.isNotBlank() }?.let { "IMEI: $it" }
                                ).joinToString(" • ")
                                if (meta.isNotBlank()) {
                                    Text(meta, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                }
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                if (!isService) {
                                    Text("${p.currentStock} ${p.unit}", fontWeight = FontWeight.Bold)
                                }
                                Text("GST ${p.gstRate}%", style = MaterialTheme.typography.labelSmall)
                            }
                        }
                    }
                }
                item {
                    AdBanner(placement = "items", adsConfig = state.adsConfig)
                }
            }
        }

        Button(
            onClick = { showAdd = true },
            modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp).height(48.dp)
        ) {
            Text("+ Create New Item")
        }
    }

    if (showAdd) {
        AlertDialog(
            onDismissRequest = { showAdd = false },
            title = { Text("Create New Item") },
            text = {
                Column(
                    modifier = Modifier.verticalScroll(rememberScrollState()),
                    verticalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(
                            selected = itemType == "product",
                            onClick = { itemType = "product" },
                            label = { Text("Product") }
                        )
                        FilterChip(
                            selected = itemType == "service",
                            onClick = { itemType = "service" },
                            label = { Text("Service") }
                        )
                    }
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Item Name *") })
                    OutlinedTextField(value = price, onValueChange = { price = it }, label = { Text("Sales Price (₹) *") })
                    if (itemType != "service") {
                        OutlinedTextField(value = buyPrice, onValueChange = { buyPrice = it }, label = { Text("Purchase Price (₹)") })
                    }
                    OutlinedTextField(value = gst, onValueChange = { gst = it }, label = { Text("GST % (0 for Non-GST)") })
                    if (itemType != "service") {
                        OutlinedTextField(value = stock, onValueChange = { stock = it }, label = { Text("Opening Stock") })
                    }
                    OutlinedTextField(value = hsnSac, onValueChange = { hsnSac = it }, label = { Text("HSN / SAC") })
                    if (itemType != "service") {
                        OutlinedTextField(value = barcode, onValueChange = { barcode = it }, label = { Text("Barcode") })
                        OutlinedTextField(value = imeiSerial, onValueChange = { imeiSerial = it }, label = { Text("IMEI / Serial") })
                    }
                }
            },
            confirmButton = {
                Button(onClick = {
                    if (name.isNotBlank()) {
                        viewModel.createProduct(
                            name = name,
                            sku = null,
                            sell = price.toDoubleOrNull() ?: 0.0,
                            buy = if (itemType == "service") 0.0 else (buyPrice.toDoubleOrNull() ?: 0.0),
                            gst = gst.toDoubleOrNull() ?: 0.0,
                            stock = if (itemType == "service") 0.0 else (stock.toDoubleOrNull() ?: 0.0),
                            itemType = itemType,
                            hsnSac = hsnSac.ifBlank { null },
                            barcode = if (itemType == "service") null else barcode.ifBlank { null },
                            imeiSerial = if (itemType == "service") null else imeiSerial.ifBlank { null }
                        )
                        showAdd = false
                        itemType = "product"
                        name = ""
                        price = ""
                        buyPrice = "0"
                        gst = "0"
                        stock = "0"
                        hsnSac = ""
                        barcode = ""
                        imeiSerial = ""
                    }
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
        Spacer(Modifier.weight(1f))
        AdBanner(placement = "reports", adsConfig = state.adsConfig)
    }
}

@Composable
fun SettingsScreen(viewModel: MainViewModel, onSwitchBusiness: () -> Unit, onLogout: () -> Unit) {
    val state by viewModel.state.collectAsState()
    val biz = state.activeBusiness

    var bizName by remember(biz?.id) { mutableStateOf(biz?.name ?: "") }
    var bizState by remember(biz?.id) { mutableStateOf(biz?.state ?: "") }
    var gstRegistered by remember(biz?.id) { mutableStateOf(biz?.gstRegistered ?: false) }
    var gstin by remember(biz?.id) { mutableStateOf(biz?.gstin ?: "") }
    var invoicePrefix by remember(biz?.id) { mutableStateOf(biz?.invoicePrefix ?: "BM") }
    var startingNumber by remember(biz?.id) { mutableStateOf((biz?.startingInvoiceNumber ?: 1).toString()) }

    LazyColumn(
        Modifier.fillMaxSize().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Text("Settings", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        }
        item {
            Card(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Business Settings", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                    Text("Logged in as: ${state.user?.email ?: ""}", style = MaterialTheme.typography.bodySmall)
                    OutlinedTextField(value = bizName, onValueChange = { bizName = it }, label = { Text("Business Name") }, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = bizState, onValueChange = { bizState = it }, label = { Text("State") }, modifier = Modifier.fillMaxWidth())
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Text("GST Registered: ${if (gstRegistered) "YES" else "NO"}", fontWeight = FontWeight.SemiBold)
                        Switch(checked = gstRegistered, onCheckedChange = { gstRegistered = it })
                    }
                    if (gstRegistered) {
                        OutlinedTextField(value = gstin, onValueChange = { gstin = it.uppercase() }, label = { Text("GSTIN") }, modifier = Modifier.fillMaxWidth())
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = invoicePrefix,
                            onValueChange = { invoicePrefix = it.uppercase() },
                            label = { Text("Invoice Prefix") },
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = startingNumber,
                            onValueChange = { startingNumber = it.filter { ch -> ch.isDigit() } },
                            label = { Text("Starting Invoice #") },
                            modifier = Modifier.weight(1f)
                        )
                    }
                    Button(
                        enabled = biz != null && bizName.isNotBlank() && (!gstRegistered || gstin.isNotBlank()),
                        onClick = {
                            if (biz != null) {
                                viewModel.updateBusinessSettings(
                                    businessId = biz.id,
                                    name = bizName,
                                    stateStr = bizState.ifBlank { null },
                                    gstRegistered = gstRegistered,
                                    gstin = if (gstRegistered) gstin.ifBlank { null } else null,
                                    phone = biz.phone,
                                    address = biz.address,
                                    invoicePrefix = invoicePrefix.ifBlank { "BM" },
                                    startingInvoiceNumber = startingNumber.toIntOrNull() ?: 1
                                )
                            }
                        },
                        modifier = Modifier.fillMaxWidth()
                    ) { Text("Save Business Settings") }
                }
            }
        }
        item {
            state.message?.let { Text(it, color = Color(0xFF16A34A), style = MaterialTheme.typography.bodySmall) }
            state.error?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall) }
        }
        item {
            Button(onClick = onSwitchBusiness, modifier = Modifier.fillMaxWidth()) { Text("Switch Business") }
        }
        item {
            OutlinedButton(onClick = { viewModel.logout(onLogout) }, modifier = Modifier.fillMaxWidth()) { Text("Sign Out") }
        }
    }
}
