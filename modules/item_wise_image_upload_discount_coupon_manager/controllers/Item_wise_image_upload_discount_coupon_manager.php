<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Item_wise_image_upload_discount_coupon_manager extends AdminController
{
    private function _opt_enabled($key, $default = true)
    {
        if (!function_exists('get_option')) {
            return $default;
        }
        $v = get_option($key);
        if ($v === null || $v === '') {
            return $default;
        }
        return (string) $v === '1';
    }

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/license');

        if (!module_license_active('item_wise_image_upload_discount_coupon_manager')) {
            if ($this->input->is_ajax_request()) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => module_license_l('module_license_required', 'item_wise_image_upload_discount_coupon_manager'),
                ]);
                exit;
            }
            set_alert('warning', module_license_l('module_license_required', 'item_wise_image_upload_discount_coupon_manager'));
            redirect(module_license_admin_url('item_wise_image_upload_discount_coupon_manager'));
        }
    }

    /**
     * Upload multiple images via AJAX
     */
    public function upload()
    {
        // Set JSON header immediately
        header('Content-Type: application/json');
        
        if (!has_permission('invoices', '', 'edit') && 
            !has_permission('proposals', '', 'edit') && 
            !has_permission('estimates', '', 'edit')) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            exit;
        }

        $item_id = $this->input->post('item_id');
        
        // Allow item_id to be 0 for new items - we'll handle it in the upload function
        // Convert to int and use 0 if empty
        $item_id = (int)($item_id ?: 0);
        
        // Note: We allow item_id = 0 for new items that haven't been saved yet
        // The images will be uploaded and can be linked later when the item is saved

        if (!isset($_FILES['images']) || empty($_FILES['images']['tmp_name'])) {
            header('HTTP/1.0 400 Bad Request');
            echo json_encode(['success' => false, 'message' => _l('item_wise_image_upload_discount_coupon_manager_file_required')]);
            exit;
        }
        
        // Check for PHP upload errors
        if (isset($_FILES['images']['error'])) {
            $errors = is_array($_FILES['images']['error']) ? $_FILES['images']['error'] : [$_FILES['images']['error']];
            foreach ($errors as $index => $error) {
                if ($error !== UPLOAD_ERR_OK) {
                    log_activity('Item Line Image Upload: File error code ' . $error . ' for file index ' . $index);
                    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                        header('HTTP/1.0 413 Request Entity Too Large');
                        echo json_encode([
                            'success' => false, 
                            'message' => 'File upload failed. PHP upload limit exceeded. Please check your PHP upload_max_filesize and post_max_size settings (should be at least 100M).'
                        ]);
                        exit;
                    }
                }
            }
        }

        // Load helper if not already loaded
        if (!function_exists('upload_item_line_images')) {
            $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        }
        
        // Check if table exists (use direct SQL for reliability)
        $table_name = db_prefix() . 'item_line_images';
        try {
            $table_check = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape_str($table_name) . "'");
            if (!$table_check || $table_check->num_rows() == 0) {
                log_activity('Item Line Image Upload: Table ' . $table_name . ' does not exist!');
                header('HTTP/1.0 500 Internal Server Error');
                echo json_encode([
                    'success' => false, 
                    'message' => 'Database table does not exist. Please reinstall the module.'
                ]);
                exit;
            }
        } catch (Exception $e) {
            log_activity('Item Line Image Upload: Error checking table - ' . $e->getMessage());
            header('HTTP/1.0 500 Internal Server Error');
            echo json_encode([
                'success' => false, 
                'message' => 'Database error: ' . $e->getMessage()
            ]);
            exit;
        }
        // Keep activity logs minimal; log only errors below.
        
        // Determine type based on request context
        $type = 'item'; // Default to 'item'
        if ($this->input->post('type')) {
            $requested_type = $this->input->post('type');
            $allowed_types = ['item', 'invoice', 'proposal', 'estimate'];
            if (in_array($requested_type, $allowed_types)) {
                $type = $requested_type;
            }
        } else {
            // Try to determine from URI
            $uri = $this->uri->uri_string();
            if (strpos($uri, 'invoice') !== false) {
                $type = 'invoice';
            } elseif (strpos($uri, 'proposal') !== false) {
                $type = 'proposal';
            } elseif (strpos($uri, 'estimate') !== false) {
                $type = 'estimate';
            }
        }
        
        try {
            $uploaded_ids = upload_item_line_images($item_id, $_FILES['images'], $type);
        } catch (Exception $e) {
            log_activity('Item Images: upload_item_line_images exception - ' . $e->getMessage());
            $uploaded_ids = [];
        }
        
        if (!empty($uploaded_ids)) {
            // Reload helper to ensure functions are available
            if (!function_exists('get_item_line_image_by_id')) {
                $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
            }
            
            // Return only the newly uploaded images, not all images for the item
            $image_data = [];
            foreach ($uploaded_ids as $image_id) {
                $img = get_item_line_image_by_id($image_id);
                if ($img) {
                    $image_data[] = [
                        'id' => $img['id'],
                        'url' => get_item_line_image_url($img),
                        'thumb_url' => get_item_line_image_url($img, true),
                        'file_name' => $img['file_name'],
                        'original_name' => $img['original_name'],
                    ];
                }
            }
            
            echo json_encode([
                'success' => true,
                'message' => _l('item_wise_image_upload_discount_coupon_manager_uploaded_successfully'),
                'images' => $image_data,
            ]);
        } else {
            // Get detailed error information
            $db_error = $this->db->error();
            $error_details = [
                'item_id' => $item_id,
                'files_received' => isset($_FILES['images']),
                'uploaded_ids_count' => count($uploaded_ids),
                'db_error' => $db_error,
                'last_query' => $this->db->last_query(),
            ];
            log_activity('Item Images: Upload failed details - ' . json_encode($error_details));
            
            header('HTTP/1.0 500 Internal Server Error');
            $error_message = _l('item_wise_image_upload_discount_coupon_manager_upload_failed');
            
            if (is_array($db_error) && isset($db_error['code']) && $db_error['code'] != 0) {
                $error_message .= ' Database error: ' . (isset($db_error['message']) ? $db_error['message'] : 'Unknown error');
            }

            echo json_encode([
                'success' => false,
                'message' => $error_message,
            ]);
        }
    }

    /**
     * Delete image via AJAX
     */
    public function delete()
    {
        if (!has_permission('invoices', '', 'edit') && 
            !has_permission('proposals', '', 'edit') && 
            !has_permission('estimates', '', 'edit')) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            exit;
        }

        $image_id = $this->input->post('image_id');
        
        if (empty($image_id)) {
            header('HTTP/1.0 400 Bad Request');
            echo json_encode(['success' => false, 'message' => 'Image ID is required']);
            exit;
        }

        $result = delete_item_line_image($image_id);
        
        if ($result) {
            echo json_encode([
                'success' => true,
                'message' => _l('item_wise_image_upload_discount_coupon_manager_deleted_successfully'),
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => _l('item_wise_image_upload_discount_coupon_manager_delete_failed'),
            ]);
        }
    }

    /**
     * Get discount value for an item via AJAX
     */
    public function get_discount()
    {
        try {
            $item_id = $this->input->post('item_id');
            
            if (empty($item_id)) {
                header('HTTP/1.0 400 Bad Request');
                echo json_encode(['success' => false, 'message' => 'Item ID is required']);
                exit;
            }

            $item_id = (int)$item_id;
            
            if ($item_id <= 0) {
                echo json_encode([
                    'success' => true,
                    'discount' => '0.00',
                ]);
                exit;
            }

            // Get discount and discount_type from itemable table
            $this->db->select('discount, discount_type');
            $this->db->where('id', $item_id);
            $item = $this->db->get(db_prefix() . 'itemable')->row();
            
            $discount = '0.00';
            $discount_type = 'percent';
            if ($item) {
                if (isset($item->discount)) {
                    $discount = number_format((float)$item->discount, get_decimal_places(), '.', '');
                }
                if (isset($item->discount_type)) {
                    $discount_type = $item->discount_type;
                }
            }
            
            echo json_encode([
                'success' => true,
                'discount' => $discount,
                'discount_type' => $discount_type,
            ]);
            
        } catch (Exception $e) {
            header('HTTP/1.0 500 Internal Server Error');
            log_activity('Item Line Image: Error in get_discount - ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Error loading discount: ' . $e->getMessage(),
                'discount' => '0.00',
            ]);
        }
    }

    /**
     * Get all images for an item via AJAX
     */
    public function get_images()
    {
        try {
            $item_id = $this->input->post('item_id');
            $type = $this->input->post('type'); // Get type from POST
            
            if (empty($item_id)) {
                header('HTTP/1.0 400 Bad Request');
                echo json_encode(['success' => false, 'message' => _l('item_wise_image_upload_discount_coupon_manager_item_id_required')]);
                exit;
            }

            // Convert to integer to ensure proper comparison
            $item_id = (int)$item_id;
            
            // Don't return images for item_id = 0 (unlinked images)
            // These should only be linked when invoice is saved
            if ($item_id <= 0) {
                echo json_encode([
                    'success' => true,
                    'images' => [],
                    'message' => 'Item ID is 0 - images will be linked when invoice is saved'
                ]);
                exit;
            }

            // Validate and sanitize type(s)
            // Supports:
            // - 'item'
            // - 'item,invoice' (comma-separated)
            // - ['item','invoice'] (array)
            $allowed_types = ['item', 'invoice', 'proposal', 'estimate'];

            if (is_string($type) && strpos($type, ',') !== false) {
                $parts = preg_split('/\s*,\s*/', $type, -1, PREG_SPLIT_NO_EMPTY);
                $parts = array_values(array_unique(array_filter($parts, function ($t) use ($allowed_types) {
                    return is_string($t) && in_array($t, $allowed_types, true);
                })));
                $type = !empty($parts) ? $parts : null;
            } elseif (is_array($type)) {
                $parts = array_values(array_unique(array_filter($type, function ($t) use ($allowed_types) {
                    return is_string($t) && in_array($t, $allowed_types, true);
                })));
                $type = !empty($parts) ? $parts : null;
            } else {
                if ($type && !in_array($type, $allowed_types, true)) {
                    $type = null; // Invalid type, ignore it
                }
            }
            
            // If type not provided, try to determine from URI
            if (!$type) {
                $uri = $this->uri->uri_string();
                if (strpos($uri, 'invoice') !== false) {
                    $type = 'invoice';
                } elseif (strpos($uri, 'proposal') !== false) {
                    $type = 'proposal';
                } elseif (strpos($uri, 'estimate') !== false) {
                    $type = 'estimate';
                } else {
                    $type = 'item'; // Default to 'item'
                }
            }

            // Check if table exists (use direct SQL for reliability)
            $table_name = db_prefix() . 'item_line_images';
            try {
                $table_check = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape_str($table_name) . "'");
                if (!$table_check || $table_check->num_rows() == 0) {
                    echo json_encode([
                        'success' => true,
                        'images' => [],
                    ]);
                    exit;
                }
            } catch (Exception $e) {
                log_activity('Item Line Image: Error checking table in get_images - ' . $e->getMessage());
                echo json_encode([
                    'success' => true,
                    'images' => [],
                ]);
                exit;
            }

            // Load helper if not already loaded
            if (!function_exists('get_item_line_images')) {
                $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
            }

            // Get images for this specific item_id, filtered by type
            $images = get_item_line_images($item_id, $type);
            $image_data = [];
            
            if (!empty($images) && is_array($images)) {
                foreach ($images as $img) {
                    if (is_array($img) && isset($img['id'])) {
                        // Double-check that this image belongs to the requested item
                        $img_item_id = isset($img['item_id']) ? (int)$img['item_id'] : 0;
                        if ($img_item_id !== $item_id) {
                            // Skip images that don't match the requested item_id
                            continue;
                        }
                        
                        $image_data[] = [
                            'id' => isset($img['id']) ? $img['id'] : 0,
                            'url' => get_item_line_image_url($img),
                            'thumb_url' => get_item_line_image_url($img, true),
                            'file_name' => isset($img['file_name']) ? $img['file_name'] : '',
                            'original_name' => isset($img['original_name']) ? $img['original_name'] : '',
                            'display_order' => isset($img['display_order']) ? $img['display_order'] : 0,
                        ];
                    }
                }
            }
            
            echo json_encode([
                'success' => true,
                'images' => $image_data,
            ]);
            
        } catch (Exception $e) {
            header('HTTP/1.0 500 Internal Server Error');
            log_activity('Item Line Image: Error in get_images - ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Error loading images: ' . $e->getMessage(),
                'images' => [],
            ]);
        }
    }

    /**
     * Get coupon info for a saved invoice/proposal/estimate (used by view-page JS)
     */
    public function get_coupon_info()
    {
        header('Content-Type: application/json');

        $rel_id = (int) $this->input->post('rel_id');
        $rel_type = (string) $this->input->post('rel_type'); // invoice|proposal|estimate

        if ($rel_id <= 0 || !in_array($rel_type, ['invoice', 'proposal', 'estimate'], true)) {
            echo json_encode([
                'success' => false,
                'message' => 'Invalid request',
            ]);
            return;
        }

        // Permission: allow any staff who can view the moduleÃ¢â‚¬â„¢s related docs.
        // Fallback to access_denied if no permission matches.
        $can = has_permission('invoices', '', 'view')
            || has_permission('invoices', '', 'edit')
            || has_permission('proposals', '', 'view')
            || has_permission('proposals', '', 'edit')
            || has_permission('estimates', '', 'view')
            || has_permission('estimates', '', 'edit');

        if (!$can) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            return;
        }

        $table = db_prefix() . $rel_type . 's';

        try {
            $this->db->select('coupon_code, coupon_discount');
            $this->db->where('id', $rel_id);
            $row = $this->db->get($table)->row();

            echo json_encode([
                'success' => true,
                'coupon_code' => $row && isset($row->coupon_code) ? $row->coupon_code : null,
                'coupon_discount' => $row && isset($row->coupon_discount) ? (float) $row->coupon_discount : 0,
            ]);
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image: Error in get_coupon_info - ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => 'Error loading coupon info',
            ]);
        }
    }

    /**
     * Update image display order
     */
    public function update_order()
    {
        if (!has_permission('invoices', '', 'edit') && 
            !has_permission('proposals', '', 'edit') && 
            !has_permission('estimates', '', 'edit')) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            exit;
        }

        $image_id = $this->input->post('image_id');
        $order = $this->input->post('order');
        
        if (empty($image_id) || $order === null) {
            header('HTTP/1.0 400 Bad Request');
            echo json_encode(['success' => false, 'message' => 'Image ID and order are required']);
            exit;
        }

        $result = update_item_line_image_order($image_id, $order);
        
        echo json_encode([
            'success' => $result,
            'message' => $result ? 'Order updated successfully' : 'Failed to update order',
        ]);
    }

    /**
     * Validate and apply coupon code
     */
    public function validate_coupon()
    {
        header('Content-Type: application/json');
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        $code = $this->input->post('code');
        $rel_id = $this->input->post('rel_id');
        $rel_type = $this->input->post('rel_type'); // invoice, proposal, estimate
        $subtotal = (float)$this->input->post('subtotal');
        
        // Allow rel_id to be 0 for new documents (not yet saved)
        if (empty($code) || $rel_id === null || $rel_id === '' || empty($rel_type)) {
            echo json_encode([
                'success' => false,
                'message' => _l('coupon_code_required')
            ]);
            exit;
        }
        
        // Validate coupon
        $validation = validate_coupon($code, $subtotal);
        
        if (!$validation['valid']) {
            echo json_encode([
                'success' => false,
                'message' => $validation['message']
            ]);
            exit;
        }
        
        // Calculate discount amount
        $coupon = $validation['coupon'];
        $discount_amount = calculate_coupon_discount($coupon, $subtotal);
        
        echo json_encode([
            'success' => true,
            'message' => _l('coupon_applied_successfully'),
            'discount' => $discount_amount,
            'discount_type' => $coupon['discount_type'],
            'discount_value' => $coupon['discount_value'],
            'coupon' => $coupon
        ]);
    }

    /**
     * Apply coupon to invoice/proposal/estimate
     */
    public function apply_coupon()
    {
        header('Content-Type: application/json');
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        if (!has_permission('invoices', '', 'edit') && 
            !has_permission('proposals', '', 'edit') && 
            !has_permission('estimates', '', 'edit')) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            exit;
        }
        
        $code = $this->input->post('code');
        $rel_id = (int)$this->input->post('rel_id');
        $rel_type = $this->input->post('rel_type'); // invoice, proposal, estimate
        $subtotal = (float)$this->input->post('subtotal');
        
        if (empty($code) || empty($rel_id) || empty($rel_type)) {
            echo json_encode([
                'success' => false,
                'message' => _l('coupon_code_required')
            ]);
            exit;
        }
        
        // Apply coupon
        $result = item_line_apply_coupon($code, $rel_id, $rel_type, $subtotal);
        
        echo json_encode($result);
    }

    /**
     * Remove coupon from invoice/proposal/estimate
     */
    public function remove_coupon()
    {
        header('Content-Type: application/json');
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        if (!has_permission('invoices', '', 'edit') && 
            !has_permission('proposals', '', 'edit') && 
            !has_permission('estimates', '', 'edit')) {
            header('HTTP/1.0 403 Forbidden');
            echo json_encode(['success' => false, 'message' => _l('access_denied')]);
            exit;
        }
        
        $rel_id = (int)$this->input->post('rel_id');
        $rel_type = $this->input->post('rel_type');
        
        if (empty($rel_id) || empty($rel_type)) {
            echo json_encode([
                'success' => false,
                'message' => _l('coupon_code_required')
            ]);
            exit;
        }
        
        $result = remove_coupon($rel_id, $rel_type);
        
        echo json_encode([
            'success' => $result,
            'message' => $result ? _l('coupon_removed_successfully') : _l('coupon_delete_failed')
        ]);
    }

    /**
     * Coupon management - List all coupons
     */
    public function coupons()
    {
        if (!$this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_coupon', true)) {
            set_alert('warning', _l('item_wise_image_upload_discount_coupon_manager_feature_disabled'));
            redirect(admin_url('item_wise_image_upload_discount_coupon_manager/settings'));
        }

        if (!is_admin()) {
            access_denied('Coupons');
        }
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        $data['title'] = _l('coupon_management');
        
        // Get coupons with error handling
        try {
            $data['coupons'] = get_all_coupons();
            if (!is_array($data['coupons'])) {
                $data['coupons'] = [];
            }
        } catch (Exception $e) {
            log_activity('Item Line Discount and Image: Error loading coupons - ' . $e->getMessage());
            $data['coupons'] = [];
            set_alert('warning', _l('error_loading_coupons'));
        }
        
        // Get base currency for formatting money
        $this->load->model('currencies_model');
        $data['base_currency'] = $this->currencies_model->get_base_currency();
        
        $this->load->view('item_wise_image_upload_discount_coupon_manager/coupons/list', $data);
    }

    /**
     * Coupon management - Create/Edit form
     */
    public function coupon($id = '')
    {
        if (!$this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_coupon', true)) {
            set_alert('warning', _l('item_wise_image_upload_discount_coupon_manager_feature_disabled'));
            redirect(admin_url('item_wise_image_upload_discount_coupon_manager/settings'));
        }

        if (!is_admin()) {
            access_denied('Coupons');
        }
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        if ($this->input->post()) {
            $data = [
                'code' => $this->input->post('code'),
                'discount_type' => $this->input->post('discount_type'),
                'discount_value' => (float)$this->input->post('discount_value'),
                'min_amount' => (float)$this->input->post('min_amount'),
                'max_uses' => $this->input->post('max_uses') ? (int)$this->input->post('max_uses') : null,
                'valid_from' => $this->input->post('valid_from') ?: null,
                'valid_until' => $this->input->post('valid_until') ?: null,
                'active' => $this->input->post('active') ? 1 : 0,
                'description' => $this->input->post('description')
            ];
            
            if ($id) {
                // Update
                if (update_coupon($id, $data)) {
                    set_alert('success', _l('coupon_updated_successfully'));
                    redirect(admin_url('item_wise_image_upload_discount_coupon_manager/coupons'));
                } else {
                    set_alert('danger', _l('coupon_update_failed'));
                }
            } else {
                // Create
                $coupon_id = create_coupon($data);
                if ($coupon_id) {
                    set_alert('success', _l('coupon_created_successfully'));
                    redirect(admin_url('item_wise_image_upload_discount_coupon_manager/coupons'));
                } else {
                    set_alert('danger', _l('coupon_create_failed'));
                }
            }
        }
        
        $data['title'] = $id ? _l('edit_coupon') : _l('create_coupon');
        $data['coupon'] = $id ? get_coupon_by_id($id) : null;
        
        if ($id && !$data['coupon']) {
            set_alert('danger', _l('coupon_not_found'));
            redirect(admin_url('item_wise_image_upload_discount_coupon_manager/coupons'));
        }
        
        // Get base currency for formatting money
        $this->load->model('currencies_model');
        $data['base_currency'] = $this->currencies_model->get_base_currency();
        
        $this->load->view('item_wise_image_upload_discount_coupon_manager/coupons/form', $data);
    }

    /**
     * Delete coupon
     */
    public function delete_coupon($id)
    {
        if (!$this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_coupon', true)) {
            set_alert('warning', _l('item_wise_image_upload_discount_coupon_manager_feature_disabled'));
            redirect(admin_url('item_wise_image_upload_discount_coupon_manager/settings'));
        }

        if (!is_admin()) {
            access_denied('Coupons');
        }
        
        // Ensure helper is loaded
        $this->load->helper('item_wise_image_upload_discount_coupon_manager/item_wise_image_upload_discount_coupon_manager');
        
        if (delete_coupon($id)) {
            set_alert('success', _l('coupon_deleted_successfully'));
        } else {
            set_alert('danger', _l('coupon_delete_failed'));
        }
        
        redirect(admin_url('item_wise_image_upload_discount_coupon_manager/coupons'));
    }

    public function settings()
    {
        if (!is_admin()) {
            access_denied('Settings');
        }

        if ($this->input->post()) {
            $enable_coupon = $this->input->post('enable_coupon') ? '1' : '0';
            $enable_item_discount = $this->input->post('enable_item_discount') ? '1' : '0';
            $enable_item_images = $this->input->post('enable_item_images') ? '1' : '0';

            if (function_exists('update_option')) {
                update_option('item_wise_image_upload_discount_coupon_manager_enable_coupon', $enable_coupon);
                update_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount', $enable_item_discount);
                update_option('item_wise_image_upload_discount_coupon_manager_enable_item_images', $enable_item_images);
            }

            set_alert('success', _l('item_wise_image_upload_discount_coupon_manager_settings_saved'));
            redirect(admin_url('item_wise_image_upload_discount_coupon_manager/settings'));
        }

        $data['title'] = _l('item_wise_image_upload_discount_coupon_manager_settings');
        $data['enable_coupon'] = $this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_coupon', true);
        $data['enable_item_discount'] = $this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_item_discount', true);
        $data['enable_item_images'] = $this->_opt_enabled('item_wise_image_upload_discount_coupon_manager_enable_item_images', true);

        $this->load->view('item_wise_image_upload_discount_coupon_manager/settings', $data);
    }

    /**
     * Save settings from main settings page
     */
    public function save()
    {
        if (!is_admin()) {
            access_denied('Settings');
        }

        if ($this->input->post()) {
            $enable_coupon = $this->input->post('enable_coupon') ? '1' : '0';
            $enable_item_discount = $this->input->post('enable_item_discount') ? '1' : '0';
            $enable_item_images = $this->input->post('enable_item_images') ? '1' : '0';

            if (function_exists('update_option')) {
                update_option('item_wise_image_upload_discount_coupon_manager_enable_coupon', $enable_coupon);
                update_option('item_wise_image_upload_discount_coupon_manager_enable_item_discount', $enable_item_discount);
                update_option('item_wise_image_upload_discount_coupon_manager_enable_item_images', $enable_item_images);
            }

            set_alert('success', _l('item_wise_image_upload_discount_coupon_manager_settings_saved'));
        }

        redirect(admin_url('settings?group=Item_wise_image_upload_discount_coupon_manager'));
    }
}



