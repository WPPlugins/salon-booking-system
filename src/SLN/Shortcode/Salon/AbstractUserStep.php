<?php
// phpcs:ignoreFile WordPress.WP.I18n.TextDomainMismatch
abstract class SLN_Shortcode_Salon_AbstractUserStep extends SLN_Shortcode_Salon_Step
{
    protected function successRegistration($values){
        SLN_Plugin::addLog("Attempting user registration for email: " . (isset($values['email']) ? $values['email'] : 'unknown'));
        
        $errors = wp_create_user($values['email'], $values['password'], $values['email']);
        if (is_wp_error($errors)) {
            SLN_Plugin::addLog("ERROR: User registration failed: " . $errors->get_error_message());
            $this->addError($errors->get_error_message());
	    return false;
        }
        
        SLN_Plugin::addLog("User created successfully with ID: " . $errors);
        
        $update = [
            'ID' => $errors,
            'role' => SLN_Plugin::USER_ROLE_CUSTOMER,
        ];
        if(isset($values['firstname'])){
            $update['first_name'] = $values['firstname'];
        }
        if(isset($values['lastname'])){
            $update['last_name'] = $values['lastname'];
        }
        
        $update_result = wp_update_user($update);
        if (is_wp_error($update_result)) {
            SLN_Plugin::addLog("WARNING: User update failed: " . $update_result->get_error_message());
        }
        
        $this->saveCustomerMeta($errors, $values);
        
        if (!$this->getPlugin()->getSettings()->isDisableNewUserWelcomeEmail()) {
            try {
                wp_new_user_notification($errors, null, 'both');
                SLN_Plugin::addLog("Welcome email sent successfully for user ID: " . $errors);
            } catch (Exception $e) {
                SLN_Plugin::addLog("WARNING: Welcome email failed: " . $e->getMessage());
            }
        }

	do_action('sln.shortcode.details.successRegistration.after_create_user', $errors, $values, $this);
        if (!$this->dispatchAuth($values['email'], $values['password'])) {
            $this->bindValues($values);
            return false;
        }
    }

    protected function saveCustomerMeta($user_id, $values)
    {
        $user_meta_fields = SLN_Enum_CheckoutFields::forRegistration()->appendSmsPrefix()->keys();
        foreach ($user_meta_fields as $k) {
            if (in_array($k, ['firstname', 'lastname', 'sms_prefix']) || !isset($values[$k])) {
                continue;
            }
            $field = SLN_Enum_CheckoutFields::getField($k);
            $type  = $field ? $field->get('type') : 'text';

            // Html fields are display-only blocks; customers never submit a value for them.
            if ($type === 'html') {
                continue;
            }

            if ($type === 'file') {
                if (!is_array($values[$k])) {
                    continue;
                }
                $data = array_map(function($file) {
                    return array(
                        'subdir' => wp_upload_dir()['subdir'],
                        'file'   => sanitize_file_name(basename((string) $file)),
                    );
                }, $values[$k]);
            } else {
                $data = $this->sanitizeCustomerMetaValue($values[$k], $type);
            }
            update_user_meta($user_id, '_sln_'.$k, $data);
        }
    }

    protected function sanitizeCustomerMetaValue($value, $type)
    {
        if (is_array($value)) {
            return array_map(function($item) use ($type) {
                return $this->sanitizeCustomerMetaValue($item, $type);
            }, $value);
        }
        $value = (string) $value;
        return $type === 'textarea' ? sanitize_textarea_field($value) : sanitize_text_field($value);
    }

    protected function dispatchAuth($username, $password)
    {
        if(empty($username)){
            $this->addError(__('username can\'t be empty', 'salon-booking-system'));
        }
        if(empty($password)){
            $this->addError(__('password can\'t be empty', 'salon-booking-system'));
        }
        if(empty($username) || empty($password)){
            return;
        }
        
        // CRITICAL FIX: Preserve booking data before login (Safari/Edge compatibility)
        // WordPress login creates a NEW session with new PHPSESSID
        // This causes booking data stored in old session to become inaccessible
        // Solution: Force save to transient BEFORE login, restore AFTER
        // Fixes "blank page with 0" issue after customer login
        $bb = $this->getPlugin()->getBookingBuilder();
        $clientId = $bb->getClientId();
        
        // Debug: Log state BEFORE login
        $isDebugMode = (isset($_GET['sln_debug']) && $_GET['sln_debug'] === '1') || 
                       (isset($_POST['sln_debug']) && $_POST['sln_debug'] === '1');
        if ($isDebugMode) {
            $oldSessionId = session_id();
            if (empty($oldSessionId)) {
                SLN_Helper_Session::maybeStart(true);
                $oldSessionId = session_id();
            }
            $oldBuilderId = spl_object_id($bb);
            
            SLN_Plugin::addLog(sprintf('[SLN DEBUG] BEFORE LOGIN: session_id=%s, client_id=%s, bb_object_id=%s, storage=%s', 
                $oldSessionId, $clientId, $oldBuilderId, $bb->isUsingTransient() ? 'transient' : 'session'));
        }
        
        if ($clientId) {
            // Save current booking data to transient using client_id
            // This preserves data even when session ID changes
            // Force switch to transient storage to persist data across session change
            $bb->forceTransientStorage();
            
            SLN_Plugin::addLog(sprintf('[Login] Saved booking data to transient with client_id: %s', $clientId));
        }
        
        global $user;
        $creds                  = array();
        $creds['user_login']    = $username;
        $creds['user_password'] = $password;
        $creds['remember']      = true;
        $user                   = wp_signon($creds, false);

        if (is_wp_error($user)) {
            $this->addError($user->get_error_message());

            return false;
        }else{
            wp_set_current_user($user->ID);
        }
        
        // AFTER login: Ensure client_id is available in new session context
        // This allows BookingBuilder to retrieve data from transient
        if ($clientId) {
            $_GET['sln_client_id'] = $clientId;
            $_POST['sln_client_id'] = $clientId;
            
            // Debug: Log state AFTER login, BEFORE reset
            if ($isDebugMode) {
                $newSessionId = session_id();
                if (empty($newSessionId)) {
                    SLN_Helper_Session::maybeStart(true);
                    $newSessionId = session_id();
                }
                SLN_Plugin::addLog(sprintf('[SLN DEBUG] AFTER LOGIN (before reset): new_session_id=%s, client_id_in_GET=%s, client_id_in_POST=%s', 
                    $newSessionId, 
                    isset($_GET['sln_client_id']) ? $_GET['sln_client_id'] : 'null',
                    isset($_POST['sln_client_id']) ? $_POST['sln_client_id'] : 'null'));
            }
            
            // CRITICAL FIX: Force BookingBuilder to be recreated with new client_id
            // The BookingBuilder is a singleton - after login we must reset it
            // so the next call to getBookingBuilder() creates a NEW instance that reads client_id from $_REQUEST
            // This fixes "blank page with 0" when BookingBuilder has no client_id to load transient data
            $this->getPlugin()->resetBookingBuilder();
            
            // Debug: Verify reset worked
            if ($isDebugMode) {
                $newBb = $this->getPlugin()->getBookingBuilder();
                $newBuilderId = spl_object_id($newBb);
                $newClientId = $newBb->getClientId();
                
                SLN_Plugin::addLog(sprintf('[SLN DEBUG] AFTER RESET: new_bb_object_id=%s, new_client_id=%s, storage=%s, data_count=%d', 
                    $newBuilderId, $newClientId, $newBb->isUsingTransient() ? 'transient' : 'session', count($newBb->getData())));
            }
            
            SLN_Plugin::addLog(sprintf('[Login] Login successful, client_id preserved and BookingBuilder reset: %s', $clientId));
        }

        return true;
    }

    public function isValid()
    {
        if ( is_user_logged_in()) {
            global $current_user;
            wp_get_current_user();
            $customer_fields = SLN_Enum_CheckoutFields::forRegistration()->appendSmsPrefix();
            if($customer_fields){
                foreach ($customer_fields as $key => $field ) {
                    $values[$key] = $field->getValue(get_current_user_id());
                }
            }
            $this->bindValues($values);
        }

        return parent::isValid();
    }

    public function unique_filename($path, $filename){
        return get_current_user_id(). '_'. (new DateTime())->getTimestamp(). '_'. $filename;
    }

    protected function bindValues($values)
    {
        $bb     = $this->getPlugin()->getBookingBuilder();
        $fields = SLN_Enum_CheckoutFields::forDetailsStep()->appendSmsPrefix();
        $fields['no_user_account'] = '';
        foreach ($fields as $fieldName => $field ) {
            $data = isset($values[$fieldName]) ? $values[$fieldName] : '';
            $filter = '';
            if (!empty($field) && $field->get('type') === 'file' && is_array($data)) {
                $data = array_map(function($file) {
                    return array(
                        'subdir' => wp_upload_dir()['subdir'],
                        'file'   => basename((string) $file),
                    );
                }, $data);
            }
            // Single-line customer fields: drop newlines and markup at input.
            // Output must still be escaped for its context.
            if (is_string($data) && in_array($fieldName, array('firstname', 'lastname', 'email', 'phone'), true)) {
                $data = sanitize_text_field($data);
            }
            $bb->set($fieldName, SLN_Func::filter($data, $filter));
        }

        $bb->save();
    }
}
