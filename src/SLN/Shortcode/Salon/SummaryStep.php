<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped
class SLN_Shortcode_Salon_SummaryStep extends SLN_Shortcode_Salon_Step
{
    const SLOT_UNAVAILABLE    = 'slotunavailable';
    const SERVICES_DATA_EMPTY = 'servicesdataempty';

    private $op;

    protected function dispatchForm()
    {
        SLN_Plugin::addLog('=== SummaryStep::dispatchForm() START ===');
        SLN_Plugin::addLog('Mode: ' . (isset($_GET['mode']) ? $_GET['mode'] : 'NONE'));
        SLN_Plugin::addLog('Booking ID in URL: ' . (isset($_GET['sln_booking_id']) ? $_GET['sln_booking_id'] : 'NONE'));
        
        // Do not block finalization on session_status() alone. Booking state is persisted in
        // session and/or transients (client_id); rejecting here caused false "expired" flows and
        // empty builder → redirect back to services with no booking created.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            SLN_Plugin::addLog('WARNING: Session not active in SummaryStep::dispatchForm — continuing (transient/client_id may still hold state)');
        }

        // Bot protection: reCAPTCHA verification
        // Note: Verification is done in the AJAX handler (SalonStep.php) before this step
        // We skip verification here because:
        // 1. AJAX handler already verified the token
        // 2. reCAPTCHA tokens can only be used once
        // 3. Re-verifying would fail and block legitimate bookings
        if (SLN_Helper_RecaptchaVerifier::isEnabled()) {
            SLN_Plugin::addLog('[reCAPTCHA] SummaryStep: Skipping verification (already done in AJAX handler)');
        }

        $bookingBuilder = $this->getPlugin()->getBookingBuilder();
        $bb     = $bookingBuilder->getLastBooking();
        SLN_Plugin::addLog('After getLastBooking(): ' . ($bb ? 'FOUND (ID: ' . $bb->getId() . ', Status: ' . $bb->getStatus() . ')' : 'NULL'));
        
        $value = isset($_POST['sln']) && isset($_POST['sln']['note']) ? sanitize_text_field(wp_unslash($_POST['sln']['note'])) : '';
        $plugin = $this->getPlugin();
        $isCreateAfterPay = /*$plugin->getSettings()->get('create_booking_after_pay') &&*/ $plugin->getSettings()->isPayEnabled();
        
        // CRITICAL: Check REQUEST instead of just GET to handle both URL params and POST form data
        // The booking ID can come from:
        // 1. POST: Hidden field <input name="sln_booking_id" value="{id}-{hash}">
        // 2. GET:  URL parameter ?sln_booking_id={id}-{hash}
        // SECURITY: resolve through SLN_Helper_BookingAccess so a bare numeric ID
        // supplied by an attacker cannot load someone else's booking (IDOR). The
        // wizard form and email pay links carry the secure "{id}-{hash}" token.
        if(isset($_REQUEST['sln_booking_id'])){
            $resolved = SLN_Helper_BookingAccess::resolve($plugin, sanitize_text_field(wp_unslash($_REQUEST['sln_booking_id'])));
            if ($resolved) {
                $bb = $resolved;
                SLN_Plugin::addLog('[SummaryStep] ✅ Successfully loaded booking #' . $bb->getId() . ' - Status: ' . $bb->getStatus());
            } else {
                // The request explicitly asked for a booking the visitor is not entitled
                // to. Do NOT silently proceed with the session booking (a different one);
                // drop it so the recovery logic below re-derives state safely. resolve()
                // already returns the session booking when the requested numeric ID
                // matches it, so legitimate in-flow requests are unaffected.
                $bb = null;
                SLN_Plugin::addLog('[SummaryStep] ❌ FAILED to load/authorize booking from sln_booking_id — ignoring unauthorized id');
            }
        }

        if(empty($bb) && isset($_GET['op'])){
            $bb = SLN_Helper_BookingAccess::resolveFromOp($plugin, sanitize_text_field(wp_unslash($_GET['op'])));
            SLN_Plugin::addLog('[SummaryStep] Getting booking from op parameter: ' . ($bb ? $bb->getId() : 'not authorized'));
        }

        // CRITICAL: Handle post-login scenario where lastId was lost but builder has data
        // This can happen after wp_signon() creates new session (blank page fix scenario)
        // The Nov 19 fix saves data to transient before login, Feb 5 enhances client_id handling
        // If getLastBooking() is NULL but builder HAS services data → create booking from builder
        // If getLastBooking() is NULL AND builder has NO data → show error (data truly lost)
        if(empty($bb)) {
            SLN_Plugin::addLog('[SummaryStep] LastBooking is NULL in dispatchForm - checking if builder has data');
            
            // Check both GET and POST for mode parameter (can be in either depending on form method)
            $mode = isset($_GET['mode']) ? sanitize_text_field(wp_unslash($_GET['mode'])) : 
                    (isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : null);
            
            // Check if BookingBuilder has services data (user completed booking flow)
            $hasServices = !empty($bookingBuilder->get('services'));
            
            SLN_Plugin::addLog(sprintf('[SummaryStep] Mode: %s, Has services: %s, Client ID: %s', 
                $mode ? $mode : 'NONE',
                $hasServices ? 'YES' : 'NO',
                isset($_REQUEST['sln_client_id']) ? $_REQUEST['sln_client_id'] : 'NONE'
            ));
            
            // If user is submitting form AND builder has services → create booking from builder data
            // This handles post-login scenario where lastId was lost but data preserved in transient
            if(!empty($mode) && $hasServices) {
                SLN_Plugin::addLog('[SummaryStep] POST-LOGIN SCENARIO: Creating booking from BookingBuilder data (lastId lost but data preserved)');
                try {
                    // Create booking with clear=false to preserve builder data for final confirmation
                    $bookingBuilder->create(SLN_Enum_BookingStatus::DRAFT, false);
                    $bb = $bookingBuilder->getLastBooking();
                    
                    if ($bb) {
                        SLN_Plugin::addLog('[SummaryStep] ✅ Booking created from builder data: ID #' . $bb->getId());
                    } else {
                        SLN_Plugin::addLog('[SummaryStep] ❌ FAILED to create booking from builder data');
                    }
                } catch (\Exception $e) {
                    SLN_Plugin::addLog('[SummaryStep] Exception creating booking: ' . $e->getMessage());
                }
            }
            
            // If still no booking, check why
            if(empty($bb)) {
                if (!$hasServices) {
                    // Builder has NO data → data was truly lost (Safari ITP issue not resolved by Feb 5 fixes)
                    SLN_Plugin::addLog("ERROR: Booking data was lost - BookingBuilder has no services");
                    SLN_Plugin::addLog("Session state: " . (isset($_SESSION) ? 'isset' : 'not set'));
                    SLN_Plugin::addLog("Session status: " . session_status());
                    SLN_Plugin::addLog("Client ID in request: " . (isset($_REQUEST['sln_client_id']) ? $_REQUEST['sln_client_id'] : 'NONE'));
                    SLN_Plugin::addLog("BookingBuilder storage mode: " . ($bookingBuilder->isUsingTransient() ? 'transient' : 'session'));
                    $this->addError(__('Booking data was lost. Please start the booking process again.', 'salon-booking-system'));
                } else {
                    // Builder HAS data but no mode → user just arrived at summary, not submitting yet
                    // This is normal - return false to let render() create the booking
                    SLN_Plugin::addLog('[SummaryStep] No booking yet, no mode parameter - returning false to let render() create booking');
                }
                return false;
            }
        }
        if(!empty($value)){
            $bb->setMeta('note', SLN_Func::filter($value));
            SLN_Plugin::addLog('[SummaryStep] Saved customer note on booking #' . $bb->getId());
        }

        // MULTI-SHOPS: restore the "current shop" from the booking BEFORE any availability
        // re-check below. The date/time picker computes availability scoped to the selected
        // shop, but the confirm / pay-later submissions (and payment-gateway returns) do not
        // carry sln[shop]. Without the shop context the sln_booking_repository_for_availability
        // filter falls back to counting bookings across EVERY shop, so a slot that is free for
        // this booking's own shop can exceed the global parallels_hour limit and be wrongly
        // rejected ("limit of parallels bookings") — even though the picker offered it.
        $this->restoreShopContextFromBooking($bb);

        $handler = new SLN_Action_Ajax_CheckDateAlt( $plugin );

        $paymentMethod = $plugin->getSettings()->isPayEnabled() ? SLN_Enum_PaymentMethodProvider::getService($plugin->getSettings()->getPaymentMethod(), $plugin) : false;
        // Check both GET and POST for mode parameter
        $mode = isset($_GET['mode']) ? sanitize_text_field(wp_unslash($_GET['mode'])) : 
                (isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : null);

        // CRITICAL DEBUG (Feb 10, 2026): Log all conditions for status determination
        SLN_Plugin::addLog(sprintf(
            '[SummaryStep] Status determination context - Mode: %s, Amount: %s, PayEnabled: %s, PayMethod: %s, Confirmation: %s',
            $mode ? $mode : 'NULL',
            $bb->getAmount(),
            $plugin->getSettings()->isPayEnabled() ? 'YES' : 'NO',
            empty($paymentMethod) ? 'EMPTY' : 'CONFIGURED',
            $plugin->getSettings()->get('confirmation') ? 'YES' : 'NO'
        ));

        if($mode == 'confirm' || empty($paymentMethod) || $bb->getAmount() <= 0.0){
            // IDEMPOTENCY GUARD: if this booking has already been finalized (e.g. a duplicated
            // confirm from a mobile double-tap, a network retry, or a back-button resubmit), do
            // NOT re-run the availability check. Once finalized the booking counts toward its own
            // slot, so re-checking reports a false "slot unavailable" — which pushes the customer
            // to rebook a different time and produces the reported "unavailable, then two
            // appointments" double booking. Treat the repeat confirm as success and let render()
            // show the thank-you for the existing booking.
            if (!in_array($bb->getStatus(), array(SLN_Enum_BookingStatus::DRAFT, SLN_Enum_BookingStatus::PENDING_PAYMENT), true)) {
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] Confirm received for already-finalized booking #%d (status: %s) — idempotent success, skipping availability re-check.',
                    $bb->getId(),
                    $bb->getStatus()
                ));
                $bookingBuilder->clear($bb->getId());
                $this->cleanupBookingLock($bb);
                return !$this->hasErrors();
            }
            // Acquire a MySQL advisory lock for this time slot before checking availability.
            // This closes the race condition window where two concurrent requests both see the
            // slot as free, both pass the availability check, and both finalize successfully —
            // resulting in a double booking. GET_LOCK is atomic at the DB level: exactly one
            // request acquires it, the other waits and then re-checks against the already-saved booking.
            $slotLockKey = $this->getSlotLockKey($bb);
            if (!$this->acquireSlotLock($slotLockKey)) {
                SLN_Plugin::addLog('[SummaryStep] ⚠️ Slot lock unavailable — concurrent booking detected. Key: ' . $slotLockKey);
                $this->addError(self::SLOT_UNAVAILABLE);
                return false;
            }
            SLN_Plugin::addLog('[SummaryStep] ✅ Slot lock acquired: ' . $slotLockKey);

            // FIX: Use getServicesMeta() instead of getAttendantsIds() to preserve services
            // where attendant = false (auto-assignment). getAttendantsIds() silently drops
            // those entries, producing an empty array and bypassing the conflict check entirely.
            // Exclude the current booking from the slot count so a re-check can never conflict
            // with itself (defense in depth alongside the idempotency guard above).
            $handler->setBooking($bb);
            $errors = $handler->checkDateTimeServicesAndAttendants($bb->getServicesMeta(), $bb->getStartsAt());
            if(!empty($errors)){
                $this->releaseSlotLock($slotLockKey);
                $this->addError(self::SLOT_UNAVAILABLE);
                return false;
            }
            $discounts = $bb->getMeta('discounts');
            foreach (is_array($discounts) ? $discounts : [] as $discount){
                $discount_ = new SLB_Discount_Wrapper_Discount($discount);
                $discount_->incrementUsagesNumber($bb->getUserId());
                $discount_->incrementTotalUsagesNumber();
            }
            if($bb->getStatus() == SLN_Enum_BookingStatus::DRAFT){
                ///$bb->setStatus($bb->getCreateStatus()); // SLN_Wrapper_Booking::getCreateStatus
                
                // CRITICAL FIX (Feb 10, 2026): Correct status logic for zero-amount bookings
                // Zero-amount bookings should be CONFIRMED, not PAID
                // Enhanced with comprehensive logging to debug status issues
                
                $amount = $bb->getAmount();
                $confirmation = SLN_Plugin::getInstance()->getSettings()->get('confirmation');
                
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] Status decision for DRAFT booking - Amount: %s, Confirmation: %s, PayMethod: %s',
                    $amount,
                    $confirmation ? 'YES' : 'NO',
                    empty($paymentMethod) ? 'EMPTY' : 'CONFIGURED'
                ));
                
                if($amount <= 0.0 && !$confirmation){
                    // Free booking, no confirmation required → CONFIRMED
                    $bb->setStatus(SLN_Enum_BookingStatus::CONFIRMED);
                    SLN_Plugin::addLog('[SummaryStep] Status set to CONFIRMED (zero amount, no confirmation)');
                } else if($amount <= 0.0 && $confirmation) {
                    // Free booking, but confirmation required → PENDING
                    $bb->setStatus(SLN_Enum_BookingStatus::PENDING);
                    SLN_Plugin::addLog('[SummaryStep] Status set to PENDING (zero amount, with confirmation)');
                } else if($confirmation) {
                    // Paid booking, confirmation required → PENDING
                    $bb->setStatus(SLN_Enum_BookingStatus::PENDING);
                    SLN_Plugin::addLog('[SummaryStep] Status set to PENDING (confirmation required)');
                } else if(empty($paymentMethod)) {
                    // No payment method configured → CONFIRMED
                    $bb->setStatus(SLN_Enum_BookingStatus::CONFIRMED);
                    SLN_Plugin::addLog('[SummaryStep] Status set to CONFIRMED (no payment method)');
                } else if($amount > 0.0) {
                    // Paid booking, payment completed → PAID
                    $bb->setStatus(SLN_Enum_BookingStatus::PAID);
                    SLN_Plugin::addLog('[SummaryStep] Status set to PAID (amount > 0, payment completed)');
                } else {
                    // Fallback for edge cases → CONFIRMED
                    $bb->setStatus(SLN_Enum_BookingStatus::CONFIRMED);
                    SLN_Plugin::addLog('[SummaryStep] Status set to CONFIRMED (fallback)');
                }
            }
            // Capture the status we just assigned so we can detect — and revert —
            // any unintended override by setPrepaidServices().
            $statusBeforePrepaid = $bb->getStatus();
            $bb->setPrepaidServices();

            // DEFENSIVE: For zero-amount bookings the guard inside setPrepaidServices()
            // should prevent it from changing CONFIRMED/PENDING to PAID, but we add an
            // explicit check here so a future refactor cannot silently re-introduce the bug.
            if ($bb->getAmount() <= 0.0 && $bb->getStatus() !== $statusBeforePrepaid) {
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] WARNING: setPrepaidServices() changed status from %s to %s on zero-amount booking #%d — reverting.',
                    $statusBeforePrepaid,
                    $bb->getStatus(),
                    $bb->getId()
                ));
                $bb->setStatus($statusBeforePrepaid);
            }

            // Booking status is now final in the DB — release the slot lock so any queued
            // concurrent request can proceed and correctly find the slot taken.
            $this->releaseSlotLock($slotLockKey);
            $bookingBuilder->clear($bb->getId());
            $this->cleanupBookingLock($bb);
            return !$this->hasErrors();
        } elseif($mode == 'later'){
            SLN_Plugin::addLog(sprintf(
                '[SummaryStep] PAY LATER mode - Amount: %s, Current Status: %s',
                $bb->getAmount(),
                $bb->getStatus()
            ));

            // IDEMPOTENCY GUARD: see the confirm branch above. A duplicated "Pay later"
            // submission on an already-finalized booking must not re-run the availability check
            // (which would conflict with the booking's own slot and falsely report it unavailable,
            // driving the customer to rebook). Treat the repeat as success.
            if (!in_array($bb->getStatus(), array(SLN_Enum_BookingStatus::DRAFT, SLN_Enum_BookingStatus::PENDING_PAYMENT), true)) {
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] Pay later received for already-finalized booking #%d (status: %s) — idempotent success, skipping availability re-check.',
                    $bb->getId(),
                    $bb->getStatus()
                ));
                $bookingBuilder->clear($bb->getId());
                $this->cleanupBookingLock($bb);
                return !$this->hasErrors();
            }

            $slotLockKey = $this->getSlotLockKey($bb);
            if (!$this->acquireSlotLock($slotLockKey)) {
                SLN_Plugin::addLog('[SummaryStep] ⚠️ Slot lock unavailable — concurrent booking detected. Key: ' . $slotLockKey);
                $this->addError(self::SLOT_UNAVAILABLE);
                return false;
            }
            SLN_Plugin::addLog('[SummaryStep] ✅ Slot lock acquired: ' . $slotLockKey);

            // Exclude the current booking from the slot count (defense in depth; see confirm branch).
            $handler->setBooking($bb);
            $errors = $handler->checkDateTimeServicesAndAttendants($bb->getServicesMeta(), $bb->getStartsAt());
            if(!empty($errors)){
                $this->releaseSlotLock($slotLockKey);
                $this->addError(self::SLOT_UNAVAILABLE);
                return false;
            }
            if(in_array($bb->getStatus(), array(SLN_Enum_BookingStatus::PENDING_PAYMENT, SLN_Enum_BookingStatus::DRAFT))){
                if($bb->getAmount() > 0.0){
                    $bb->setStatus(SLN_Enum_BookingStatus::PAY_LATER);
                    SLN_Plugin::addLog('[SummaryStep] PAY LATER - Status set to PAY_LATER (amount > 0)');
                }else{
                    // CRITICAL FIX (Feb 10, 2026): For zero-amount "Pay Later" bookings
                    // Set correct status BEFORE calling setPrepaidServices() to prevent override
                    $correctStatus = $bb->getCreateStatus();
                    SLN_Plugin::addLog(sprintf(
                        '[SummaryStep] PAY LATER - Zero amount, setting status to: %s (from getCreateStatus)',
                        $correctStatus
                    ));
                    $bb->setStatus($correctStatus);
                    $bb->setPrepaidServices();
                    
                    // DEFENSIVE: Verify status wasn't changed by setPrepaidServices
                    $finalStatus = $bb->getStatus();
                    if ($finalStatus !== $correctStatus) {
                        SLN_Plugin::addLog(sprintf(
                            '[SummaryStep] WARNING: Status changed after setPrepaidServices from %s to %s - reverting',
                            $correctStatus,
                            $finalStatus
                        ));
                        $bb->setStatus($correctStatus);
                    }
                }
            }

            $this->releaseSlotLock($slotLockKey);
            $bookingBuilder->clear($bb->getId());
            $this->cleanupBookingLock($bb);
            return !$this->hasErrors();
        }elseif(isset($_GET['op']) || $mode){
            SLN_Plugin::addLog(sprintf(
                '[SummaryStep] Payment gateway return - Mode: %s, Op: %s, Booking ID: %d, Status: %s',
                $mode ? $mode : 'NONE',
                isset($_GET['op']) ? sanitize_text_field($_GET['op']) : 'NONE',
                $bb->getId(),
                $bb->getStatus()
            ));
            
            if ($bookingBuilder && method_exists($bookingBuilder, 'forceTransientStorage')) {
                $bookingBuilder->forceTransientStorage();
            }
            if($error = $paymentMethod->dispatchThankyou($this, $bb)){
                $this->addError($error);
                SLN_Plugin::addLog('[SummaryStep] Payment gateway returned error: ' . $error);
            }

            // DEFENSIVE: Reload $bb from the database after the payment handler returns.
            // IPN handlers (and some other payment methods) update the booking status through
            // a freshly-created booking object, leaving $bb with a stale post_status.
            // Without this reload, the DRAFT check below would incorrectly call
            // setStatus(getCreateStatus() = DRAFT) and overwrite a freshly-PAID booking.
            if ($bb && $bb->getId()) {
                clean_post_cache($bb->getId());
                $bb->reload();
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] Reloaded booking #%d after dispatchThankyou — status is now: %s',
                    $bb->getId(),
                    $bb->getStatus()
                ));
            }

            // PAYMENT INTEGRITY GUARD: only treat this as a completed payment when the
            // gateway returned NO error AND markPaid() actually promoted the booking to a
            // paid status. dispatchThankyou() returns an error string when the payment was
            // NOT completed (cancelled / abandoned / failed); in that case the booking must
            // stay DRAFT and must NEVER be promoted to a real status (e.g. PENDING). The
            // post-payment availability re-check below assumed the payment had already been
            // captured and forced PENDING on a slot conflict — which finalized unpaid
            // bookings into visible "Pending" appointments.
            $paymentCompleted = empty($error) && in_array(
                $bb->getStatus(),
                array(SLN_Enum_BookingStatus::PAID, SLN_Enum_BookingStatus::CONFIRMED),
                true
            );

            if ($paymentCompleted) {
                // Re-check availability AFTER payment has been captured.
                // The slot could have become unavailable (another booking, settings change) during
                // the time the customer was on the external payment page. Because the payment has
                // already been captured at this point we cannot simply reject the booking — doing
                // so would leave the customer charged with no appointment. Instead we confirm the
                // booking but mark it PENDING so the salon owner is alerted and can decide whether
                // to honour it or issue a refund.
                // Wrapped in try/catch: a validation exception must never crash the payment flow
                // after the customer has already been charged.
                try {
                    $handler->setBooking($bb); // Exclude current booking from slot count to prevent false conflicts
                    $gatewayAvailErrors = $handler->checkDateTimeServicesAndAttendants($bb->getServicesMeta(), $bb->getStartsAt());
                    if ( ! empty($gatewayAvailErrors) ) {
                        SLN_Plugin::addLog(sprintf(
                            '[SummaryStep] WARNING: Slot unavailable after payment gateway return for booking #%d. Errors: %s',
                            $bb->getId(),
                            implode(' | ', array_map(function($e){ return is_array($e) ? reset($e) : $e; }, $gatewayAvailErrors))
                        ));
                        // Override status to PENDING so admin is alerted rather than auto-confirming
                        // an out-of-hours or double-booked slot.
                        if ( $bb->getStatus() !== SLN_Enum_BookingStatus::PENDING ) {
                            $bb->setStatus(SLN_Enum_BookingStatus::PENDING);
                            SLN_Plugin::addLog('[SummaryStep] Booking #' . $bb->getId() . ' forced to PENDING due to post-payment availability conflict.');
                        }
                    }
                } catch (\Exception $e) {
                    SLN_Plugin::addLog('[SummaryStep] Post-payment availability check threw exception (booking proceeds normally): ' . $e->getMessage());
                }
            } else {
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] Payment NOT completed for booking #%d (status: %s, error: %s) — leaving booking unpromoted; it will not become a real appointment.',
                    $bb->getId(),
                    $bb->getStatus(),
                    !empty($error) ? $error : 'none'
                ));
            }
        } elseif (!empty($paymentMethod) && $bb->getAmount() > 0.0) {
            // PENDING_PAYMENT / PAY_LATER bookings arriving via email Pay link have no 'mode'
            // because the link is a direct URL (not a form submission). Return false without
            // an error so render() can display the summary + payment form.
            if (in_array($bb->getStatus(), array(
                SLN_Enum_BookingStatus::PENDING_PAYMENT,
                SLN_Enum_BookingStatus::PAY_LATER,
                SLN_Enum_BookingStatus::PENDING,
            ))) {
                SLN_Plugin::addLog('[SummaryStep] dispatchForm: ' . $bb->getStatus() . ' booking with no mode — deferring to render() to show payment form');
                return false;
            }
            // For DRAFT bookings in the normal flow: user somehow submitted without clicking Pay.
            SLN_Plugin::addLog('[SummaryStep] dispatchForm: paid booking (amount > 0) with no matching handler — refusing to clear state');
            $this->addError(
                __('Please use the payment button to pay now, or Pay later if available. If the problem continues, refresh the page and try again.', 'salon-booking-system')
            );
            return false;
        }
        if(!$this->hasErrors()){
            $bookingBuilder->clear($bb->getId());
            $this->cleanupBookingLock($bb);
        }
        if(!empty($paymentMethod) && in_array($bb->getStatus(), array(SLN_Enum_BookingStatus::PAY_LATER, SLN_Enum_BookingStatus::PENDING_PAYMENT))){
            return false;
        }
        if($bb->getStatus() == SLN_Enum_BookingStatus::DRAFT){
            // PAYMENT INTEGRITY GUARD (defense in depth): when online payment is enabled and
            // this booking requires payment (amount > 0), it must NOT be promoted out of DRAFT
            // unless the payment was actually completed. If we still reach here in DRAFT while
            // a payment was required and errors are present (i.e. the payment was not completed),
            // keep the booking as DRAFT so an unpaid booking can never leak into a visible
            // status such as Pending / Confirmed / Paid.
            $payRequired = $this->getPlugin()->getSettings()->isPayEnabled() && $bb->getAmount() > 0.0;
            if ($payRequired && $this->hasErrors()) {
                SLN_Plugin::addLog(sprintf(
                    '[SummaryStep] PAYMENT INTEGRITY GUARD: booking #%d kept as DRAFT — payment required but not completed.',
                    $bb->getId()
                ));
            } else {
                $bb->setStatus($bb->getCreateStatus());
            }
        }

        return !$this->hasErrors();
    }

    public function render()
    {
        $bb = $this->getPlugin()->getBookingBuilder();

        // EMAIL PAY LINK: When a customer arrives via the "PAY" button in a Payment Pending
        // email, there is no active session (fresh browser visit). The booking ID is carried
        // in the URL as sln_booking_id. Inject it into the builder so that getLastBooking()
        // works for both this method and the summary view template.
        if (!$bb->get('services') && !$bb->getLastBooking() && isset($_GET['sln_booking_id'])) {
            // SECURITY: only inject a booking the visitor is authorized for. The email
            // "PAY" link carries the secure "{id}-{hash}" token, so an attacker cannot
            // supply a bare numeric ID to disclose someone else's booking (IDOR).
            try {
                $emailPayBooking = SLN_Helper_BookingAccess::resolve($this->getPlugin(), sanitize_text_field(wp_unslash($_GET['sln_booking_id'])));
                if ($emailPayBooking && in_array($emailPayBooking->getStatus(), array(
                    SLN_Enum_BookingStatus::PENDING_PAYMENT,
                    SLN_Enum_BookingStatus::PAY_LATER,
                    SLN_Enum_BookingStatus::PENDING,
                ))) {
                    $emailPayBookingId = $emailPayBooking->getId();
                    SLN_Plugin::addLog(sprintf(
                        '[SummaryStep] Email pay link: injecting booking #%d (status: %s) into builder',
                        $emailPayBookingId,
                        $emailPayBooking->getStatus()
                    ));
                    // clear($id, false) sets lastId without wiping builder data
                    $bb->clear($emailPayBookingId, false);
                }
            } catch (Exception $e) {
                SLN_Plugin::addLog('[SummaryStep] Email pay link: failed to load/authorize booking: ' . $e->getMessage());
            }
        }

        // Debug: Log booking builder state
        SLN_Plugin::addLog('SummaryStep::render() - Start');
        SLN_Plugin::addLog('Has services: ' . ($bb->get('services') ? 'YES' : 'NO'));
        SLN_Plugin::addLog('Is valid: ' . ($bb->isValid() ? 'YES' : 'NO'));
        SLN_Plugin::addLog('Has last booking: ' . ($bb->getLastBooking() ? 'YES (ID: ' . $bb->getLastBooking()->getId() . ')' : 'NO'));
        if (!$bb->get('services')) {
            SLN_Plugin::addLog('Services data: ' . print_r($bb->get('services'), true));
        }
        
        // CRITICAL FIX (Feb 10, 2026): Ensure logged-in users have customer data loaded
        // Regression bug where logged-in users selecting "Pay Later" would create bookings
        // without customer data. This proactively loads their data from WordPress user profile.
        if (is_user_logged_in()) {
            $this->ensureLoggedInUserDataIsLoaded($bb);
        }
        
        // Check if we have services data - this is enough to display the summary
        // Full validation (isValid) is too strict for display - it checks availability
        // which can fail if time passed or slots got taken. Strict validation happens
        // in dispatchForm() when user submits the booking.
        if($bb->get('services')){
            SLN_Plugin::addLog('SummaryStep::render() - Path A: Has services data, rendering summary');
            
            // Check validation for logging purposes only
            $isValid = $bb->isValid();
            SLN_Plugin::addLog('SummaryStep::render() - Validation status: ' . ($isValid ? 'VALID' : 'INVALID (will validate again on submission)'));
            
            $data = $this->getViewData();
            
            // Only apply lock check if booking doesn't already exist
            // This prevents blocking the same user on subsequent renders
            $existingBooking = $bb->getLastBooking();
            
            // Lock check removed - was causing false positives
            // The system has other availability checks that prevent double-bookings

            do_action('sln.shortcode.summary.dispatchForm.before_booking_creation', $this, $bb);
            
            if ( ! $this->hasErrors() ) {
                SLN_Plugin::addLog('SummaryStep::render() - Creating booking in DRAFT status');
                
                try {
                    // CRITICAL: Pass $clear = false to prevent wiping booking data after draft creation
                    // The builder's data is needed for the final confirmation step
                    // Explicit clear() calls after finalization (lines 157, 203, 215) still work as expected
                    $bb->create(SLN_Enum_BookingStatus::DRAFT, false);
                    
                    $draftBooking = $bb->getLastBooking();
                    if ($draftBooking) {
                        SLN_Plugin::addLog(sprintf(
                            '[SummaryStep] ✓ DRAFT booking created successfully - ID: %d, Status: %s, Customer: %s %s',
                            $draftBooking->getId(),
                            $draftBooking->getStatus(),
                            $draftBooking->getFirstname(),
                            $draftBooking->getLastname()
                        ));
                    } else {
                        SLN_Plugin::addLog('[SummaryStep] ✗ CRITICAL: create() succeeded but getLastBooking() returned NULL');
                    }

                    // Re-check the slot before the customer can pay. The summary's pay
                    // buttons, and checkouts that leave the form from here (WooCommerce),
                    // never reach the confirm-time check in dispatchForm(), so a slot that
                    // was never valid (or was taken meanwhile) would be paid for and
                    // confirmed. Same check as confirm, so it rejects nothing confirm
                    // would accept.
                    if ($draftBooking && !$this->isSlotStillAvailable($draftBooking)) {
                        $this->addError(self::SLOT_UNAVAILABLE);
                    }

                    // Pass BookingBuilder to extensions for backward compatibility
                    // Extensions like SalonMultishop and Discount expect the builder object
                    // They can call $bb->getLastBooking() themselves if they need the booking
                    do_action('sln.shortcode.summary.dispatchForm.after_booking_creation', $bb);
                    
                } catch (Exception $e) {
                    SLN_Plugin::addLog('[SummaryStep] ✗✗✗ EXCEPTION during booking creation: ' . $e->getMessage());
                    SLN_Plugin::addLog('[SummaryStep] Stack trace: ' . $e->getTraceAsString());
                    
                    // Send critical error notification
                    if (class_exists('SLN_Helper_ErrorNotification')) {
                        SLN_Helper_ErrorNotification::send(
                            'BOOKING_CREATION_EXCEPTION',
                            'Exception during DRAFT booking creation in SummaryStep',
                            "Error: " . $e->getMessage() . "\n\nStack Trace:\n" . $e->getTraceAsString()
                        );
                    }
                    
                    // Add user-facing error
                    $this->addError(__('Unable to create booking. Please try again or contact us.', 'salon-booking-system'));
                }
            } else {
                SLN_Plugin::addLog('SummaryStep::render() - Has errors, not creating booking: ' . print_r($this->getErrors(), true));
            }
            return parent::render();
        }elseif($bb->getLastBooking()){
            SLN_Plugin::addLog('SummaryStep::render() - Path B: Has existing booking');
            $data = $this->getViewData();
            $bb = $bb->getLastBooking();
            
            $custom_url = apply_filters('sln.shortcode.render.custom_url', false, $this->getStep(), $this->getShortcode(), $bb);
            if ($custom_url) {
                SLN_Plugin::addLog('SummaryStep::render() - Redirecting to custom URL: ' . $custom_url);
                $this->redirect($custom_url);
                wp_die();
            }
            return parent::render();
        }else{
            SLN_Plugin::addLog('SummaryStep::render() - Path C: Fallback (ERROR PATH)');
            if(empty($bb->get('services'))){
                // Option 2 safety net: capture rich diagnostics before bouncing so the (mobile/iOS-only)
                // failure can be confirmed directly from log.txt without depending on the on-page debug
                // panel, which disappears on the redirect. This records WHICH recovery channel was missing.
                $sessionHasBuilderData = isset($_SESSION['SLN_Wrapper_Booking_Builder']) && !empty($_SESSION['SLN_Wrapper_Booking_Builder']);
                SLN_Plugin::addLog(sprintf(
                    'SummaryStep::render() - ERROR: No services data, redirecting to services step | client_id=%s, using_transient=%s, session_id=%s, session_has_builder_data=%s, session_anchor=%s, request_keys=%s',
                    method_exists($bb, 'getClientId') ? $bb->getClientId() : 'n/a',
                    (method_exists($bb, 'isUsingTransient') && $bb->isUsingTransient()) ? 'YES' : 'NO',
                    session_id(),
                    $sessionHasBuilderData ? 'YES' : 'NO',
                    isset($_SESSION[SLN_Service_BookingPersistence::SESSION_ANCHOR_KEY]) ? $_SESSION[SLN_Service_BookingPersistence::SESSION_ANCHOR_KEY] : 'NONE',
                    implode(',', array_keys($this->getSanitizedRequestArgs()))
                ));
                $this->addError(self::SERVICES_DATA_EMPTY);
                // Must pass explicit booking page URL: during DOING_AJAX, add_query_arg() alone uses
                // REQUEST_URI (admin-ajax.php), which yields a broken URL and WordPress responds with "0".
                $payId       = $this->getPlugin()->getSettings()->getPayPageId();
                $servicesUrl = $payId ? get_permalink($payId) : home_url('/');
                $requestArgs = $this->getSanitizedRequestArgs();
                if (isset($requestArgs['lang'])) {
                    $servicesUrl = add_query_arg('lang', $requestArgs['lang'], $servicesUrl);
                }
                // Tag the bounce so the services step (or analytics) can explain the reset to the
                // customer instead of silently dropping them at the top of the funnel.
                $servicesUrl = add_query_arg('sln_booking_expired', '1', $servicesUrl);
                $this->redirect(add_query_arg(array('sln_step_page' => 'services'), $servicesUrl));
                return parent::render(); // Return content after redirect for AJAX
            }else{
                SLN_Plugin::addLog('SummaryStep::render() - ERROR: Slot unavailable');
                $this->addError(self::SLOT_UNAVAILABLE);
                return parent::render();
            }
        }
    }

    public function setOp($op){
        $this->op = $op;
    }

    public function getViewData(){
        $ret = parent::getViewData();
        $formAction = $ret['formAction'];

        $requestArgs = $this->getSanitizedRequestArgs();
        $baseAction  = $this->buildBaseUrl($formAction, $requestArgs);

        $bookingBuilder = $this->getPlugin()->getBookingBuilder();
        $lastBooking = $bookingBuilder->getLastBooking();
        $lastBookingId = $lastBooking ? $lastBooking->getId() : null;
        // SECURITY: expose the per-booking secure token ("{id}-{hash}") to the
        // client instead of the bare numeric ID, so the confirm/later/pay links
        // cannot be enumerated. Consumers resolve it via SLN_Helper_BookingAccess.
        $lastBookingToken = $lastBooking ? $lastBooking->getUniqueId() : null;
        $clientId = $bookingBuilder->getClientId();

        if ($this->getPlugin()->getSettings()->isPayEnabled() && empty($clientId) && method_exists($bookingBuilder, 'forceTransientStorage')) {
            $clientId = $bookingBuilder->forceTransientStorage();
        }

        $commonArgs = $this->getCommonUrlArgs($requestArgs, $clientId);

        $laterUrl = add_query_arg(
            array_merge(
                $commonArgs,
                array(
                    'mode' => 'later',
                    'submit_'. $this->getStep() => 'next',
                    'sln_step_page' => $this->getStep(),
                )
            ),
            $baseAction
        );

        $confirmUrl = add_query_arg(
            array_merge(
                $commonArgs,
                array(
                    'mode' => 'confirm',
                    'submit_'. $this->getStep() => 'next',
                    'sln_step_page' => $this->getStep(),
                )
            ),
            $baseAction
        );
        $confirmUrl = apply_filters('sln.booking.thankyou-step.get-confirm-url', $confirmUrl);

        if (!empty($clientId)) {
            $confirmUrl = add_query_arg('sln_client_id', $clientId, $confirmUrl);
            $laterUrl   = add_query_arg('sln_client_id', $clientId, $laterUrl);
        }

        if (!empty($lastBookingToken)) {
            $confirmUrl = add_query_arg('sln_booking_id', $lastBookingToken, $confirmUrl);
            $laterUrl   = add_query_arg('sln_booking_id', $lastBookingToken, $laterUrl);
        }

        $data = array(
            'booking' => $lastBooking,
            'confirmUrl' => $confirmUrl,
            'laterUrl' => $laterUrl,
        );
        
        if($this->getPlugin()->getSettings()->isPayEnabled()){
            $payBase = $this->getPlugin()->getSettings()->getPayPageId()
                ? get_permalink($this->getPlugin()->getSettings()->getPayPageId())
                : $baseAction;

            $payUrl = add_query_arg(
                array_merge(
                    $commonArgs,
                    array(
                        'mode' => $this->getPlugin()->getSettings()->getPaymentMethod(),
                        'submit_'. $this->getStep() => 'next',
                        'sln_step_page' => $this->getStep(),
                    )
                ),
                $payBase
            );

            if (!empty($clientId)) {
                $payUrl = add_query_arg('sln_client_id', $clientId, $payUrl);
            }
            if (!empty($lastBookingToken)) {
                $payUrl = add_query_arg('sln_booking_id', $lastBookingToken, $payUrl);
            }

            $payUrl = apply_filters('sln.booking.thankyou-step.get-pay-url', $payUrl);
            $data['payUrl'] = $payUrl;
            $data['payOp'] = $this->op;
        }
        return array_merge($ret, $data);
    }

    private function getSanitizedRequestArgs()
    {
        $args = $_GET;
        if (isset($args['page_id']) && strpos($args['page_id'], '?') !== false) {
            $parts = explode('?', $args['page_id'], 2);
            $args['page_id'] = $parts[0];
            if (!empty($parts[1])) {
                parse_str($parts[1], $extra);
                $args = array_merge($extra, $args);
            }
        }
        return $args;
    }

    private function buildBaseUrl($url, array $queryArgs)
    {
        $base = remove_query_arg(array_keys($queryArgs), $url);
        if (isset($queryArgs['page_id'])) {
            $base = add_query_arg('page_id', $queryArgs['page_id'], $base);
        }
        return $base;
    }

    private function getCommonUrlArgs(array $requestArgs, $clientId)
    {
        $common = array();
        if (isset($requestArgs['lang'])) {
            $common['lang'] = $requestArgs['lang'];
        }
        if (isset($requestArgs['pay_remaining_amount'])) {
            $common['pay_remaining_amount'] = $requestArgs['pay_remaining_amount'];
        }
        if (isset($requestArgs['mode']) && !in_array($requestArgs['mode'], array('confirm', 'later'), true)) {
            $common['mode'] = $requestArgs['mode'];
        }
        if (!empty($clientId) && !isset($common['sln_client_id'])) {
            $common['sln_client_id'] = $clientId;
        }
        return $common;
    }

    public function redirect($url)
    {
        if ($this->isAjax()) {
            throw new SLN_Action_Ajax_RedirectException($url);
        } else {
            wp_redirect($url);die;
        }
    }

    public function isAjax()
    {
        return defined('DOING_AJAX') && DOING_AJAX;
    }

    public function getTitleKey(){
        return 'Booking summary';
    }

    public function getTitleLabel(){
        return __('Booking summary', 'salon-booking-system');
    }

    /**
     * Ensure logged-in user's customer data is loaded into BookingBuilder
     * 
     * CRITICAL FIX added Feb 10, 2026 to prevent regression bug where logged-in users
     * would create bookings without customer data when selecting "Pay Later"
     * 
     * This method proactively loads customer data from WordPress user profile if it's
     * missing from the BookingBuilder. This ensures the booking will always have customer
     * information regardless of how the user navigated through the booking flow.
     * 
     * @param SLN_Wrapper_Booking_Builder $bb The booking builder instance
     */
    private function ensureLoggedInUserDataIsLoaded($bb)
    {
        // Check if customer data is already present
        $hasCustomerData = !empty($bb->get('firstname')) || !empty($bb->get('email'));
        
        if ($hasCustomerData) {
            // Data already present, no action needed
            SLN_Plugin::addLog('[Summary Step] Customer data already present in BookingBuilder');
            return;
        }
        
        // Customer data missing - this is the bug scenario
        // Load data from logged-in user's WordPress profile
        SLN_Plugin::addLog('[Summary Step] WARNING: Customer data missing for logged-in user, loading from profile...');
        
        $loadedFields = array();
        $customer_fields = SLN_Enum_CheckoutFields::forRegistration()->appendSmsPrefix();
        
        foreach ($customer_fields as $key => $field) {
            $currentValue = $bb->get($key);
            
            // Only load if field is empty
            if (empty($currentValue)) {
                $value = $field->getValue(get_current_user_id());
                
                if (!empty($value)) {
                    $bb->set($key, $value);
                    $loadedFields[] = $key;
                }
            }
        }
        
        if (!empty($loadedFields)) {
            // Save the loaded data to ensure it persists
            $bb->save();
            
            $fieldsLoaded = implode(', ', $loadedFields);
            SLN_Plugin::addLog(sprintf(
                '[Summary Step] ✓ Loaded customer data from user profile: %s',
                $fieldsLoaded
            ));
            
            // Log user context for debugging
            SLN_Plugin::addLog(sprintf(
                '[Summary Step] User context - ID: %d, Session: %s, Storage: %s',
                get_current_user_id(),
                session_id(),
                $bb->isUsingTransient() ? 'transient' : 'session'
            ));
        } else {
            // This is a critical issue - logged-in user but no data in profile either
            SLN_Plugin::addLog('[Summary Step] ✗ ERROR: No customer data in user profile either');
        }
    }

    /**
     * Restore the Multi-Shops "current shop" from the booking being finalized.
     *
     * The date/time picker computes availability scoped to the selected shop, but the
     * confirm / pay-later submissions (and payment-gateway returns) do not carry sln[shop].
     * Without the shop context the sln_booking_repository_for_availability filter falls back
     * to counting bookings across every shop, so a slot that is genuinely free for THIS shop
     * can exceed the global parallels_hour limit and be rejected — even though the picker just
     * offered it. Setting the current shop here keeps the confirm availability check consistent
     * with the picker. No-op on single-shop installs (guarded by class_exists). Mirrors the
     * shop-context restore SLN_Plugin performs when rendering booking emails.
     *
     * @param SLN_Wrapper_Booking $bb
     */
    /**
     * Whether the booking's services/assistants are still free at its date and time
     * (the booking itself excluded), using the same check as the confirm step.
     *
     * @param SLN_Wrapper_Booking $booking
     * @return bool
     */
    private function isSlotStillAvailable(SLN_Wrapper_Booking $booking)
    {
        $this->restoreShopContextFromBooking($booking);
        $errors = $this->checkCustomerAvailability(function () use ($booking) {
            $handler = new SLN_Action_Ajax_CheckDateAlt($this->getPlugin());
            $handler->setBooking($booking);

            return $handler->checkDateTimeServicesAndAttendants($booking->getServicesMeta(), $booking->getStartsAt());
        }, $booking->getStartsAt());
        if (empty($errors)) {
            return true;
        }
        SLN_Plugin::addLog(sprintf(
            '[SummaryStep] Slot unavailable before payment for draft #%d: %s',
            $booking->getId(),
            implode(' | ', array_map(function ($e) { return is_array($e) ? reset($e) : $e; }, $errors))
        ));
        return false;
    }

    private function restoreShopContextFromBooking(SLN_Wrapper_Booking $bb)
    {
        if (!class_exists('\SalonMultishop\Addon')) {
            return;
        }

        $shopId = $bb->getMeta('shop');
        if (empty($shopId)) {
            return;
        }

        \SalonMultishop\Addon::getInstance()->setCurrentShop($shopId);
        // The availability filter also inspects $_GET['shop']; mirror the canonical
        // context-restore used by SLN_Plugin so both channels agree for the rest of the request.
        $_GET['shop'] = $shopId;

        SLN_Plugin::addLog(sprintf(
            '[SummaryStep] Multi-Shops: restored current shop #%s from booking #%d before availability check',
            $shopId,
            $bb->getId()
        ));
    }

    /**
     * Return a stable MySQL lock key for the booking's time slot.
     * Returns null if the booking has no valid start time (degenerate case).
     *
     * @param SLN_Wrapper_Booking $bb
     * @return string|null
     */
    private function getSlotLockKey(SLN_Wrapper_Booking $bb)
    {
        $startsAt = $bb->getStartsAt();
        if (!($startsAt instanceof DateTime)) {
            SLN_Plugin::addLog('[SummaryStep] WARNING: getSlotLockKey — booking has no valid start time, skipping lock');
            return null;
        }
        // Same lock as the back-end editor and the PWA (SLN_Helper_SlotLock).
        return SLN_Helper_SlotLock::key($startsAt);
    }

    /**
     * Acquire a MySQL advisory lock for the given slot key.
     *
     * Uses MySQL GET_LOCK() which is atomic at the database level — exactly one PHP
     * request wins the lock; concurrent requests wait up to $timeout seconds and
     * then fail. The lock is automatically released when the MySQL connection closes
     * (end of the PHP request), so it can never be permanently orphaned.
     *
     * @param string|null $key     Lock name (≤64 chars for MySQL).
     * @param int         $timeout Seconds to wait before giving up (default 2).
     * @return bool True if the lock was acquired (or key is null), false otherwise.
     */
    private function acquireSlotLock($key, $timeout = 2)
    {
        if ($key === null) {
            return true;
        }
        global $wpdb;
        $result = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        SLN_Plugin::addLog(sprintf('[SummaryStep] GET_LOCK(%s, %d) → %s', $key, $timeout, var_export($result, true)));
        return $result === '1';
    }

    /**
     * Release a MySQL advisory lock previously acquired via acquireSlotLock().
     *
     * @param string|null $key
     */
    private function releaseSlotLock($key)
    {
        if ($key === null) {
            return;
        }
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        SLN_Plugin::addLog('[SummaryStep] 🔓 Slot lock released: ' . $key);
    }

    /**
     * Clean up the transient lock when a booking is deleted
     * 
     * @param SLN_Wrapper_Booking $booking
     */
    private function cleanupBookingLock($booking){
        $service_ids   = implode('-', $booking->getServicesIds());
        $attendant_ids = implode('-', array_values($booking->getAttendantsIds()));
        $start_time    = $booking->getStartsAt()->format('Y-m-d H:i:s');
        
        $lock_key = 'booking_lock_' . md5($service_ids . '_' . $attendant_ids . '_' . $start_time);
        delete_transient($lock_key);
    }
}
