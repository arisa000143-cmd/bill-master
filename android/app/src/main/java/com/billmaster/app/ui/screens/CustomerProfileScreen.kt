package com.billmaster.app.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.billmaster.app.data.api.InvoiceSummaryDto
import com.billmaster.app.viewmodel.MainViewModel

@Composable
fun CustomerProfileScreen(
    viewModel: MainViewModel,
    customerId: Long,
    onBack: () -> Unit
) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    val ledger = state.customerLedger

    var payTarget by remember { mutableStateOf<InvoiceSummaryDto?>(null) }
    var payAmt by remember { mutableStateOf("") }
    var payMethod by remember { mutableStateOf("upi") }

    LaunchedEffect(customerId) {
        viewModel.loadCustomerLedger(customerId)
    }

    Column(Modifier.fillMaxSize().padding(16.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconButton(onClick = onBack) {
                Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Back")
            }
            Text("Customer Profile", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        }

        if (state.loading && ledger == null) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator()
            }
            return
        }

        val cust = ledger?.customer ?: state.customers.firstOrNull { it.id == customerId }
        val summary = ledger?.summary
        val bills = ledger?.invoices ?: emptyList()

        LazyColumn(
            modifier = Modifier.fillMaxSize(),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            contentPadding = PaddingValues(vertical = 8.dp)
        ) {
            item {
                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(cust?.name ?: "Customer", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                        Text("Phone: ${cust?.phone ?: "N/A"}", style = MaterialTheme.typography.bodyMedium)
                        Text("Address: ${cust?.address?.ifBlank { "N/A" } ?: "N/A"}", style = MaterialTheme.typography.bodyMedium)
                    }
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    KpiCard("Total Bills", "${summary?.totalBills ?: bills.size}", Modifier.weight(1f))
                    KpiCard("Total Sales", "₹${summary?.totalSales ?: "0.00"}", Modifier.weight(1f))
                }
            }

            item {
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    KpiCard("Total Paid", "₹${summary?.totalPaid ?: "0.00"}", Modifier.weight(1f))
                    KpiCard("Pending Balance", "₹${summary?.pendingBalance ?: "0.00"}", Modifier.weight(1f))
                }
            }

            item {
                Text("All Bills (${bills.size})", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            }

            if (bills.isEmpty()) {
                item {
                    Text("No bills found for this customer.", style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            } else {
                items(bills) { inv ->
                    val remaining = inv.balanceDue ?: "0.00"
                    val isPaid = inv.paymentStatus == "paid"
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                                Column {
                                    Text(inv.invoiceNumber, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                                    Text(inv.invoiceDate, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                                }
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
                            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                Text("Total: ₹${inv.grandTotal}", style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.SemiBold)
                                Text("Paid: ₹${inv.amountPaid ?: "0.00"}", style = MaterialTheme.typography.bodySmall)
                                Text("Remaining: ₹$remaining", style = MaterialTheme.typography.bodySmall, color = if (isPaid) Color(0xFF16A34A) else Color(0xFFDC2626), fontWeight = FontWeight.SemiBold)
                            }
                            HorizontalDivider()
                            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                Button(
                                    onClick = {
                                        val msg = "Hello ${cust?.name ?: ""},\nInvoice: ${inv.invoiceNumber}\nDate: ${inv.invoiceDate}\nTotal: ₹${inv.grandTotal}\nRemaining: ₹$remaining\nFrom: ${state.activeBusiness?.name ?: "BILL MASTER"}"
                                        viewModel.shareInvoicePdfOnWhatsApp(context, inv.id, inv.invoiceNumber, cust?.phone, msg)
                                    },
                                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF16A34A))
                                ) { Text("WhatsApp PDF") }
                                OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, false) }) {
                                    Text("Share PDF")
                                }
                                OutlinedButton(onClick = { viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, true) }) {
                                    Text("Print")
                                }
                                if (!isPaid) {
                                    OutlinedButton(onClick = {
                                        payTarget = inv
                                        payAmt = remaining
                                        payMethod = "upi"
                                    }) {
                                        Text("Record Payment")
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    payTarget?.let { inv ->
        val methods = listOf("cash", "upi", "bank_transfer", "card", "cheque")
        AlertDialog(
            onDismissRequest = { payTarget = null },
            title = { Text("Record Payment (${inv.invoiceNumber})") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(
                        value = payAmt,
                        onValueChange = { payAmt = it },
                        label = { Text("Amount Received (₹)") },
                        modifier = Modifier.fillMaxWidth()
                    )
                    Text("Payment Method", style = MaterialTheme.typography.labelMedium)
                    Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        methods.forEach { m ->
                            FilterChip(
                                selected = payMethod == m,
                                onClick = { payMethod = m },
                                label = { Text(m.replace("_", " ").uppercase()) }
                            )
                        }
                    }
                }
            },
            confirmButton = {
                Button(onClick = {
                    val amt = payAmt.toDoubleOrNull() ?: 0.0
                    if (amt > 0) {
                        viewModel.recordPayment(customerId, inv.id, amt, payMethod)
                    }
                    payTarget = null
                }) { Text("Save Payment") }
            },
            dismissButton = { TextButton(onClick = { payTarget = null }) { Text("Cancel") } }
        )
    }
}
