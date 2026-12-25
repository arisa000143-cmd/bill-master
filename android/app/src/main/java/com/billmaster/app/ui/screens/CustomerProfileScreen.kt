package com.billmaster.app.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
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
import com.billmaster.app.data.api.InvoiceSummaryDto
import com.billmaster.app.viewmodel.MainViewModel

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CustomerProfileScreen(
    customerId: Long,
    viewModel: MainViewModel,
    onBack: () -> Unit,
    onCreateBillForCustomer: (Long) -> Unit
) {
    val state by viewModel.state.collectAsState()
    val context = LocalContext.current
    var selectedTab by remember { mutableStateOf(0) } // 0 = Transactions, 1 = Details
    var payInvoiceTarget by remember { mutableStateOf<InvoiceSummaryDto?>(null) }
    var payAmount by remember { mutableStateOf("") }
    var showEdit by remember { mutableStateOf(false) }

    LaunchedEffect(customerId) {
        viewModel.loadCustomerLedger(customerId)
    }

    val ledger = state.customerLedger
    val cust = ledger?.customer
    val sum = ledger?.summary
    val avatarChar = cust?.name?.firstOrNull()?.uppercaseChar()?.toString() ?: "C"

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(cust?.name ?: "Customer Profile") },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(Icons.Default.ArrowBack, contentDescription = "Back")
                    }
                },
                actions = {
                    if (cust != null) {
                        IconButton(onClick = { showEdit = true }) {
                            Icon(Icons.Default.Edit, contentDescription = "Edit")
                        }
                        IconButton(onClick = {
                            viewModel.deleteCustomer(cust.id)
                            onBack()
                        }) {
                            Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                        }
                    }
                }
            )
        }
    ) { padding ->
        if (state.loading && cust == null) {
            Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) {
                CircularProgressIndicator()
            }
        } else if (cust == null) {
            Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) {
                Text("Customer not found.")
            }
        } else {
            Box(Modifier.fillMaxSize().padding(padding)) {
                LazyColumn(
                    Modifier.fillMaxSize().padding(horizontal = 16.dp),
                    contentPadding = PaddingValues(top = 12.dp, bottom = 84.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    item {
                        Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween) {
                            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                                Box(
                                    Modifier.size(48.dp).background(Color(0xFFDCFCE7), RoundedCornerShape(10.dp)),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Text(avatarChar, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium, color = Color(0xFF166534))
                                }
                                Spacer(Modifier.width(12.dp))
                                Column {
                                    Text(cust.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                                    Text(
                                        "₹${sum?.pendingBalance ?: "0.00"} ↓",
                                        fontWeight = FontWeight.Bold,
                                        color = if ((sum?.pendingBalance?.toDoubleOrNull() ?: 0.0) > 0) Color(0xFF16A34A) else Color(0xFF64748B)
                                    )
                                }
                            }
                            Text("Customer", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }

                    item {
                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            OutlinedButton(
                                onClick = {
                                    val firstUnpaid = ledger.invoices.firstOrNull { it.paymentStatus != "paid" }
                                    if (firstUnpaid != null) {
                                        payInvoiceTarget = firstUnpaid
                                        payAmount = firstUnpaid.balanceDue ?: firstUnpaid.grandTotal
                                    }
                                },
                                modifier = Modifier.weight(1f)
                            ) {
                                Text("Record Payment")
                            }
                            Button(
                                onClick = {
                                    val msg = "Hello ${cust.name},\nFriendly reminder from ${state.activeBusiness?.name ?: "BILL MASTER"}: Your pending balance is ₹${sum?.pendingBalance ?: "0.00"}.\nThank you!"
                                    viewModel.shareOnWhatsApp(context, cust.phone, msg)
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF16A34A)),
                                modifier = Modifier.weight(1f)
                            ) {
                                Text("Send Reminder")
                            }
                        }
                    }

                    item {
                        TabRow(selectedTabIndex = selectedTab) {
                            Tab(selected = selectedTab == 0, onClick = { selectedTab = 0 }, text = { Text("Transactions (${sum?.totalBills ?: 0})") })
                            Tab(selected = selectedTab == 1, onClick = { selectedTab = 1 }, text = { Text("Details") })
                        }
                    }

                    if (selectedTab == 1) {
                        item {
                            Card(Modifier.fillMaxWidth()) {
                                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                    Text("Phone: ${cust.phone ?: "-"}", fontWeight = FontWeight.SemiBold)
                                    Text("Address: ${cust.address ?: "-"}")
                                    HorizontalDivider()
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text("Total Bills")
                                        Text("${sum?.totalBills ?: 0}", fontWeight = FontWeight.Bold)
                                    }
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text("Total Sales")
                                        Text("₹${sum?.totalSales ?: "0.00"}", fontWeight = FontWeight.Bold)
                                    }
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text("Total Paid")
                                        Text("₹${sum?.totalPaid ?: "0.00"}", fontWeight = FontWeight.Bold, color = Color(0xFF16A34A))
                                    }
                                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Text("Pending Balance")
                                        Text("₹${sum?.pendingBalance ?: "0.00"}", fontWeight = FontWeight.Bold, color = Color(0xFFDC2626))
                                    }
                                }
                            }
                        }
                    } else {
                        if (ledger.invoices.isEmpty()) {
                            item {
                                Card(Modifier.fillMaxWidth()) {
                                    Text("No bills for this customer yet.", Modifier.padding(16.dp))
                                }
                            }
                        } else {
                            items(ledger.invoices) { inv ->
                                val isPaid = inv.paymentStatus == "paid"
                                Card(Modifier.fillMaxWidth()) {
                                    Column(Modifier.padding(14.dp)) {
                                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                                            Column {
                                                Text("Bill #${inv.invoiceNumber}", fontWeight = FontWeight.Bold)
                                                Text(inv.invoiceDate, style = MaterialTheme.typography.bodySmall)
                                            }
                                            Column(horizontalAlignment = Alignment.End) {
                                                Text("₹${inv.grandTotal}", fontWeight = FontWeight.Bold)
                                                Box(
                                                    Modifier
                                                        .background(if (isPaid) Color(0xFFDCFCE7) else Color(0xFFFEE2E2), RoundedCornerShape(6.dp))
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
                                        Spacer(Modifier.height(6.dp))
                                        Text("Paid: ₹${inv.amountPaid ?: "0.00"}  •  Remaining: ₹${inv.balanceDue ?: "0.00"}", style = MaterialTheme.typography.bodySmall)
                                        Spacer(Modifier.height(8.dp))
                                        HorizontalDivider()
                                        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                            if (!isPaid) {
                                                TextButton(onClick = {
                                                    payInvoiceTarget = inv
                                                    payAmount = inv.balanceDue ?: inv.grandTotal
                                                }) { Text("₹↓ Record Manually") }
                                            } else {
                                                TextButton(onClick = {
                                                    viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, print = false)
                                                }) { Text("Download PDF") }
                                            }
                                            TextButton(onClick = {
                                                viewModel.shareOrPrintInvoicePdf(context, inv.id, inv.invoiceNumber, print = true)
                                            }) { Text("Print") }
                                            TextButton(onClick = {
                                                val msg = "Hello ${cust.name},\nBill: ${inv.invoiceNumber}\nTotal: ₹${inv.grandTotal}\nRemaining: ₹${inv.balanceDue ?: "0.00"}"
                                                viewModel.shareInvoicePdfOnWhatsApp(context, inv.id, inv.invoiceNumber, cust.phone, msg)
                                            }) { Text("WhatsApp", color = Color(0xFF16A34A), fontWeight = FontWeight.SemiBold) }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                Button(
                    onClick = { onCreateBillForCustomer(cust.id) },
                    modifier = Modifier.align(Alignment.BottomCenter).padding(16.dp).fillMaxWidth().height(48.dp)
                ) {
                    Text("+ Bill / Invoice")
                }
            }
        }
    }

    payInvoiceTarget?.let { inv ->
        AlertDialog(
            onDismissRequest = { payInvoiceTarget = null },
            title = { Text("Record Payment (${inv.invoiceNumber})") },
            text = {
                OutlinedTextField(
                    value = payAmount,
                    onValueChange = { payAmount = it },
                    label = { Text("Amount Received (₹)") },
                    modifier = Modifier.fillMaxWidth()
                )
            },
            confirmButton = {
                Button(onClick = {
                    val amt = payAmount.toDoubleOrNull() ?: 0.0
                    if (amt > 0) {
                        viewModel.recordPayment(customerId, inv.id, amt) {
                            viewModel.loadCustomerLedger(customerId)
                        }
                    }
                    payInvoiceTarget = null
                }) { Text("Save Payment") }
            },
            dismissButton = { TextButton(onClick = { payInvoiceTarget = null }) { Text("Cancel") } }
        )
    }

    if (showEdit && cust != null) {
        CustomerFormDialog(
            title = "Edit Customer",
            initialName = cust.name,
            initialPhone = cust.phone ?: "",
            initialAddress = cust.address ?: "",
            onDismiss = { showEdit = false },
            onSave = { n, p, a ->
                viewModel.updateCustomer(cust.id, n, p, a)
                showEdit = false
                viewModel.loadCustomerLedger(customerId)
            }
        )
    }
}
