package com.billmaster.app.ui.screens

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.net.Uri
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
import com.billmaster.app.data.api.InvoiceItemInput
import com.billmaster.app.data.api.InvoiceSummaryDto
import com.billmaster.app.viewmodel.MainViewModel
import java.time.LocalDate
import kotlin.math.roundToInt

private fun round2(value: Double): Double = (value * 100.0).roundToInt() / 100.0
private fun fmt2(value: Double): String = String.format("%.2f", round2(value))

private fun readContactFromUri(context: Context, contactUri: Uri): Pair<String, String>? {
    val resolver = context.contentResolver
    var contactId: String? = null
    var displayName = ""
    resolver.query(contactUri, arrayOf(ContactsContract.Contacts._ID, ContactsContract.Contacts.DISPLAY_NAME), null, null, null)?.use { c ->
        if (c.moveToFirst()) {
            contactId = c.getString(0)
            displayName = c.getString(1) ?: ""
        }
    }
    if (contactId == null) return null
    var phone = ""
    resolver.query(
        ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
        arrayOf(ContactsContract.CommonDataKinds.Phone.NUMBER),
        "${ContactsContract.CommonDataKinds.Phone.CONTACT_ID} = ?",
        arrayOf(contactId),
        null
    )?.use { p ->
        if (p.moveToFirst()) {
            phone = p.getString(0) ?: ""
        }
    }
    return Pair(displayName.trim(), phone.trim())
}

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
                        colors = CardDefaults.cardColors(containerColor = Color(0xFFFDECEC))
                    ) {
                        Column(Modifier.padding(14.dp)) {
                            Text("₹${d?.monthlySales ?: "0.00"}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Color(0xFF0F172A))
                            Text("Monthly Sales", style = MaterialTheme.typography.labelMedium, color = Color(0xFF2563EB), fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    KpiCard("Today Sales", "₹${d?.todaySales ?: "0.00"}", Modifier.weight(1f))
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
        }

        // Bottom Floating Action Bar (matching screenshot layout)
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
fun CreateInvoiceScreen(viewModel: MainViewModel, onDone: () -> Unit) {
    val state by viewModel.state.collectAsState()
    var selectedCustomerId by remember { mutableStateOf(state.customers.firstOrNull()?.id ?: 0L) }
    var isGst by remember { mutableStateOf(true) }
    var discountStr by remember { mutableStateOf("0") }
    var paidStr by remember { mutableStateOf("0") }
    var showProductPicker by remember { mutableStateOf(false) }

    val rows = remember { mutableStateListOf(DraftInvoiceRow()) }

    val subtotal = rows.sumOf { row ->
        val q = row.qty.toDoubleOrNull() ?: 0.0
        val r = row.rate.toDoubleOrNull() ?: 0.0
        round2(q * r)
    }
    val taxTotal = if (isGst) {
        rows.sumOf { row ->
            val q = row.qty.toDoubleOrNull() ?: 0.0
            val r = row.rate.toDoubleOrNull() ?: 0.0
            val g = row.gstRate.toDoubleOrNull() ?: 0.0
            round2((round2(q * r) * g) / 100.0)
        }
    } else 0.0
    val discount = (discountStr.toDoubleOrNull() ?: 0.0).coerceIn(0.0, subtotal)
    val grandTotal = round2((subtotal - discount) + taxTotal)
    val amountPaid = (paidStr.toDoubleOrNull() ?: 0.0).coerceIn(0.0, grandTotal)
    val balanceDue = round2(grandTotal - amountPaid)

    LazyColumn(
        Modifier.fillMaxSize().padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text("Create Bill / Invoice", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(if (isGst) "GST" else "Non-GST", style = MaterialTheme.typography.labelLarge)
                    Spacer(Modifier.width(6.dp))
                    Switch(checked = isGst, onCheckedChange = { isGst = it })
                }
            }
        }

        if (state.customers.isEmpty()) {
            item { Text("Please add a Party/Customer first in the Parties tab.") }
        } else {
            item {
                Text("Select Customer / Party", style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.SemiBold)
                Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    state.customers.forEach { c ->
                        val active = (if (selectedCustomerId > 0) selectedCustomerId else state.customers.first().id) == c.id
                        FilterChip(
                            selected = active,
                            onClick = { selectedCustomerId = c.id },
                            label = { Text(c.name) }
                        )
                    }
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Button(onClick = { showProductPicker = true }, modifier = Modifier.weight(1f)) {
                        Text("+ Pick Saved Item")
                    }
                    OutlinedButton(onClick = { rows.add(DraftInvoiceRow(gstRate = if (isGst) "18" else "0")) }, modifier = Modifier.weight(1f)) {
                        Text("+ Custom Item")
                    }
                }
            }

            itemsIndexed(rows) { idx, row ->
                val q = row.qty.toDoubleOrNull() ?: 0.0
                val r = row.rate.toDoubleOrNull() ?: 0.0
                val g = if (isGst) (row.gstRate.toDoubleOrNull() ?: 0.0) else 0.0
                val lineBase = round2(q * r)
                val lineTax = round2((lineBase * g) / 100.0)
                val lineTotal = round2(lineBase + lineTax)

                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            Text("Item #${idx + 1}", fontWeight = FontWeight.Bold)
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text("₹${fmt2(lineTotal)}", fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.primary)
                                if (rows.size > 1) {
                                    IconButton(onClick = { rows.removeAt(idx) }) {
                                        Icon(Icons.Default.Delete, contentDescription = "Remove")
                                    }
                                }
                            }
                        }
                        OutlinedTextField(
                            value = row.name,
                            onValueChange = { rows[idx] = row.copy(name = it) },
                            label = { Text("Item Name") },
                            modifier = Modifier.fillMaxWidth()
                        )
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
                            if (isGst) {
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
                    OutlinedTextField(
                        value = paidStr,
                        onValueChange = { paidStr = it },
                        label = { Text("Paid (₹)") },
                        modifier = Modifier.weight(1f)
                    )
                    TextButton(onClick = { paidStr = fmt2(grandTotal) }) {
                        Text("Full Paid")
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
                        if (isGst) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("GST Tax")
                                Text("₹${fmt2(taxTotal)}")
                            }
                        }
                        HorizontalDivider(Modifier.padding(vertical = 4.dp))
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text("Grand Total", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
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
                                gstRate = if (isGst) (it.gstRate.toDoubleOrNull() ?: 0.0) else 0.0
                            )
                        }
                        viewModel.createInvoice(
                            customerId = cid,
                            type = if (isGst) "gst_invoice" else "non_gst_invoice",
                            date = LocalDate.now().toString(),
                            discountType = "flat",
                            discountValue = discount,
                            paid = amountPaid,
                            items = itemsPayload,
                            onDone = onDone
                        )
                    },
                    enabled = validItems.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth().height(50.dp)
                ) {
                    Text("Save Bill (₹${fmt2(grandTotal)})")
                }
            }
        }
    }

    if (showProductPicker) {
        AlertDialog(
            onDismissRequest = { showProductPicker = false },
            title = { Text("Pick Saved Item") },
            text = {
                LazyColumn(Modifier.heightIn(max = 320.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    if (state.products.isEmpty()) {
                        item { Text("No saved products yet. Add items in the Items tab.") }
                    } else {
                        items(state.products) { p ->
                            Card(Modifier.fillMaxWidth().clickable {
                                val newRow = DraftInvoiceRow(
                                    productId = p.id,
                                    name = p.name,
                                    qty = "1",
                                    rate = p.sellingPrice,
                                    gstRate = if (isGst) p.gstRate else "0"
                                )
                                if (rows.size == 1 && rows[0].name.isBlank()) {
                                    rows[0] = newRow
                                } else {
                                    rows.add(newRow)
                                }
                                showProductPicker = false
                            }) {
                                Row(Modifier.padding(12.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column {
                                        Text(p.name, fontWeight = FontWeight.Bold)
                                        Text("Stock: ${p.currentStock} ${p.unit} • GST ${p.gstRate}%", style = MaterialTheme.typography.bodySmall)
                                    }
                                    Text("₹${p.sellingPrice}", fontWeight = FontWeight.Bold)
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = { TextButton(onClick = { showProductPicker = false }) { Text("Close") } }
        )
    }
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
                                    viewModel.shareOnWhatsApp(context, inv.customerPhone, msg)
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF16A34A))
                            ) { Text("WhatsApp") }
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
    val context = LocalContext.current
    var search by remember { mutableStateOf("") }
    var onlyToCollect by remember { mutableStateOf(false) }
    var showAdd by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var stateStr by remember { mutableStateOf("") }

    val contactPickerLauncher = rememberLauncherForActivityResult(ActivityResultContracts.PickContact()) { uri ->
        if (uri != null) {
            readContactFromUri(context, uri)?.let { (cName, cPhone) ->
                name = cName
                phone = cPhone
                showAdd = true
            }
        }
    }

    val permissionLauncher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted) {
            contactPickerLauncher.launch(null)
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
                Text("Parties", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                OutlinedButton(onClick = {
                    if (ContextCompat.checkSelfPermission(context, Manifest.permission.READ_CONTACTS) == PackageManager.PERMISSION_GRANTED) {
                        contactPickerLauncher.launch(null)
                    } else {
                        permissionLauncher.launch(Manifest.permission.READ_CONTACTS)
                    }
                }) {
                    Icon(Icons.Default.Contacts, contentDescription = null)
                    Spacer(Modifier.width(4.dp))
                    Text("Import Contact")
                }
            }
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = search,
                onValueChange = { search = it },
                placeholder = { Text("Search party name or phone...") },
                modifier = Modifier.fillMaxWidth()
            )
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = !onlyToCollect, onClick = { onlyToCollect = false }, label = { Text("All") })
                FilterChip(selected = onlyToCollect, onClick = { onlyToCollect = true }, label = { Text("To Collect") })
            }
            Spacer(Modifier.height(8.dp))
            LazyColumn(contentPadding = PaddingValues(bottom = 72.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(filtered) { c ->
                    val bal = c.outstandingBalance?.toDoubleOrNull() ?: 0.0
                    Card(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(14.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(c.name, fontWeight = FontWeight.Bold)
                                Text("Customer • ${c.phone ?: "No phone"}", style = MaterialTheme.typography.bodySmall)
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text("₹${c.outstandingBalance ?: "0.00"}", fontWeight = FontWeight.Bold)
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
                }
            }
        }

        Button(
            onClick = { showAdd = true },
            modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp).height(48.dp)
        ) {
            Text("+ Create Party")
        }
    }

    if (showAdd) {
        AlertDialog(
            onDismissRequest = { showAdd = false },
            title = { Text("Create Party / Customer") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Name *") })
                    OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Phone (for WhatsApp)") })
                    OutlinedTextField(value = stateStr, onValueChange = { stateStr = it }, label = { Text("State (Optional)") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    if (name.isNotBlank()) {
                        viewModel.createCustomer(name, phone.ifBlank { null }, stateStr.ifBlank { null }, null)
                        showAdd = false; name = ""; phone = ""; stateStr = ""
                    }
                }) { Text("Save") }
            },
            dismissButton = { TextButton(onClick = { showAdd = false }) { Text("Cancel") } }
        )
    }
}

@Composable
fun ProductListScreen(viewModel: MainViewModel) {
    val state by viewModel.state.collectAsState()
    var search by remember { mutableStateOf("") }
    var lowStockOnly by remember { mutableStateOf(false) }
    var showAdd by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var price by remember { mutableStateOf("") }
    var buyPrice by remember { mutableStateOf("0") }
    var gst by remember { mutableStateOf("0") }
    var stock by remember { mutableStateOf("0") }

    val filtered = state.products.filter { p ->
        val matches = search.isBlank() || p.name.contains(search, ignoreCase = true) || (p.sku?.contains(search, ignoreCase = true) == true)
        val isLow = (p.currentStock.toDoubleOrNull() ?: 0.0) <= (p.lowStockThreshold.toDoubleOrNull() ?: 5.0)
        matches && (!lowStockOnly || isLow)
    }

    Box(Modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize().padding(16.dp)) {
            Text("Items", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = search,
                onValueChange = { search = it },
                placeholder = { Text("Search items...") },
                modifier = Modifier.fillMaxWidth()
            )
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = lowStockOnly, onClick = { lowStockOnly = !lowStockOnly }, label = { Text("Low Stock") })
            }
            Spacer(Modifier.height(8.dp))
            LazyColumn(contentPadding = PaddingValues(bottom = 72.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(filtered) { p ->
                    Card(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(14.dp).fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Column(Modifier.weight(1f)) {
                                Text(p.name, fontWeight = FontWeight.Bold)
                                Spacer(Modifier.height(4.dp))
                                Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                                    Text("Sales: ₹${p.sellingPrice}", style = MaterialTheme.typography.bodySmall)
                                    Text("Purchase: ₹${p.purchasePrice}", style = MaterialTheme.typography.bodySmall)
                                }
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text("${p.currentStock} ${p.unit}", fontWeight = FontWeight.Bold)
                                Text("GST ${p.gstRate}%", style = MaterialTheme.typography.labelSmall)
                            }
                        }
                    }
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
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Item Name *") })
                    OutlinedTextField(value = price, onValueChange = { price = it }, label = { Text("Sales Price (₹) *") })
                    OutlinedTextField(value = buyPrice, onValueChange = { buyPrice = it }, label = { Text("Purchase Price (₹)") })
                    OutlinedTextField(value = gst, onValueChange = { gst = it }, label = { Text("GST % (0 for Non-GST)") })
                    OutlinedTextField(value = stock, onValueChange = { stock = it }, label = { Text("Opening Stock") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    if (name.isNotBlank()) {
                        viewModel.createProduct(
                            name,
                            null,
                            price.toDoubleOrNull() ?: 0.0,
                            buyPrice.toDoubleOrNull() ?: 0.0,
                            gst.toDoubleOrNull() ?: 0.0,
                            stock.toDoubleOrNull() ?: 0.0
                        )
                        showAdd = false; name = ""; price = ""; buyPrice = "0"; gst = "0"; stock = "0"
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
