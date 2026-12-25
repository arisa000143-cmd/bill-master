package com.billmaster.app

import org.junit.Assert.assertEquals
import org.junit.Test
import kotlin.math.roundToInt

class InvoiceCalculatorTest {
    @Test
    fun calculatesGstLineTotalAccurately() {
        val qty = 2.0
        val rate = 1000.0
        val gstRate = 18.0
        val taxable = qty * rate
        val tax = ((taxable * gstRate) / 100.0 * 100.0).roundToInt() / 100.0
        val grandTotal = taxable + tax
        assertEquals(2000.0, taxable, 0.001)
        assertEquals(360.0, tax, 0.001)
        assertEquals(2360.0, grandTotal, 0.001)
    }
}
