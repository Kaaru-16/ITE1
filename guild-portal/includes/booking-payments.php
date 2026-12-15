<?php require_once __DIR__ . '/../api/payment-store.php'; ?>
<section id="bookingPayments" class="panel-card" aria-labelledby="paymentsHeading">
    <h3 id="paymentsHeading" class="card-heading">Payments</h3>
    <p class="field-value" data-payment-message role="status"></p>
    <button type="button" class="btn-ghost-sm" data-payment-retry hidden>Retry loading payments</button>
    <div data-payment-content hidden>
        <div class="info-grid-3 detail-highlights">
            <div><span class="field-label">Booking total</span><p class="field-value" data-payment-total></p></div>
            <div><span class="field-label">Amount received</span><p class="field-value" data-payment-paid></p></div>
            <div><span class="field-label">Outstanding balance</span><p class="field-value" data-payment-balance></p></div>
        </div>
        <p class="payment-status">
            <span data-payment-status></span><span class="field-value" data-payment-due></span>
            <span class="field-label" data-payment-preference hidden></span>
        </p>
        <form data-payment-due-form hidden>
            <div class="form-group">
                <label for="paymentDueDate">Balance due date</label>
                <input class="form-control" id="paymentDueDate" name="due_date" type="date">
            </div>
            <button type="submit" class="btn-gold-full">Save due date</button>
        </form>
        <form data-payment-record-form hidden>
            <h4 class="field-value">Record a payment received</h4>
            <div class="payment-fields">
                <div class="form-group">
                    <label for="paymentAmount">Amount (PHP)</label>
                    <input class="form-control" id="paymentAmount" name="amount" type="number" inputmode="decimal" min="0.01" step="0.01" required>
                </div>
                <div class="form-group">
                    <label for="paymentReceivedOn">Date received</label>
                    <input class="form-control" id="paymentReceivedOn" name="received_on" type="date" required>
                </div>
                <div class="form-group">
                    <label for="paymentMethod">Payment method</label>
                    <select class="form-control" id="paymentMethod" name="method" required>
                        <option value="">Choose a method</option>
                        <?php foreach (PAYMENT_METHODS as $value => $label): ?>
                            <option value="<?= $value ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="paymentReceipt">Receipt reference (optional)</label>
                    <input class="form-control" id="paymentReceipt" name="receipt_reference" maxlength="100">
                </div>
            </div>
            <button type="submit" class="btn-gold-full">Record payment</button>
        </form>
        <h4 class="field-value">Payment history</h4>
        <p class="field-label" data-payment-empty>No payments recorded yet.</p>
        <ul data-payment-history aria-label="Payment history"></ul>
    </div>
</section>
