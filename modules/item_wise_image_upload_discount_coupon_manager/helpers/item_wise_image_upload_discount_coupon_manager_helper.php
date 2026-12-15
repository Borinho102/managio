<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Get all item line images
 * @param  int $item_id Item ID
 * @param  string $type Optional type filter ('item', 'invoice', 'proposal', 'estimate')
 * @return array
 */
function get_item_line_images($item_id, $type = null)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_images';
    
    // Ensure item_id is an integer, not an array
    if (is_array($item_id)) {
        // If array, try to get the first element or 'id' key
        $item_id = isset($item_id['id']) ? (int)$item_id['id'] : (isset($item_id[0]) ? (int)$item_id[0] : 0);
    } else {
        $item_id = (int)$item_id;
    }
    
    // Return empty array if item_id is invalid
    if ($item_id <= 0) {
        return [];
    }
    
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            return [];
        }
        
        $CI->db->reset_query();
        $CI->db->where('item_id', $item_id);
        
        // Filter by type(s) if provided
        // $type can be:
        // - null/''  => no filtering
        // - 'item'   => filter single type
        // - 'item,invoice' => filter multiple types
        // - ['item','invoice'] => filter multiple types
        if ($type !== null && $type !== '') {
            $allowed_types = ['item', 'invoice', 'proposal', 'estimate'];

            $types = [];
            if (is_array($type)) {
                $types = $type;
            } elseif (is_string($type) && strpos($type, ',') !== false) {
                $types = preg_split('/\s*,\s*/', $type, -1, PREG_SPLIT_NO_EMPTY);
            } else {
                $types = [$type];
            }

            // Sanitize
            $types = array_values(array_unique(array_filter($types, function ($t) use ($allowed_types) {
                return is_string($t) && in_array($t, $allowed_types, true);
            })));

            if (count($types) === 1) {
                $CI->db->where('type', $types[0]);
            } elseif (count($types) > 1) {
                $CI->db->where_in('type', $types);
            }
        }
        
        $CI->db->order_by('display_order', 'ASC');
        $CI->db->order_by('id', 'ASC');
        
        $result = $CI->db->get($table_name);
        $db_error = $CI->db->error();
        
        if (is_array($db_error) && isset($db_error['code']) && $db_error['code'] != 0) {
            return [];
        }
        
        if ($result) {
            $images = $result->result_array();
            $filtered_images = [];
            $seen_files = [];
            $seen_ids = [];
            
            foreach ($images as $image) {
                $file_name = isset($image['file_name']) ? $image['file_name'] : '';
                $original_name = isset($image['original_name']) ? $image['original_name'] : '';
                $image_id = isset($image['id']) ? (int)$image['id'] : 0;
                
                if ($image_id <= 0 || isset($seen_ids[$image_id])) {
                    continue;
                }
                
                if (preg_match('/_thumb\.(jpg|jpeg|png|gif|webp)$/i', $file_name) || 
                    preg_match('/_thumb\.(jpg|jpeg|png|gif|webp)$/i', $original_name)) {
                    continue;
                }
                
                if (empty($file_name)) {
                    continue;
                }
                
                $file_key = strtolower(trim($file_name));
                if (!empty($file_key) && isset($seen_files[$file_key])) {
                    continue;
                }
                
                $seen_ids[$image_id] = true;
                if (!empty($file_key)) {
                    $seen_files[$file_key] = $image;
                }
                
                $filtered_images[] = $image;
            }
            
            return $filtered_images;
        }
    } catch (Exception $e) {
        return [];
    }
    
    return [];
}

/**
 * Get first item line image for an item (singular - for backward compatibility)
 * @param  int $item_id Item ID
 * @return array|false
 */
function get_item_line_image($item_id)
{
    // Ensure item_id is an integer, not an array
    if (is_array($item_id)) {
        $item_id = isset($item_id['id']) ? (int)$item_id['id'] : (isset($item_id[0]) ? (int)$item_id[0] : 0);
    } else {
        $item_id = (int)$item_id;
    }
    
    if ($item_id <= 0) {
        return false;
    }
    
    try {
        $images = get_item_line_images($item_id);
        if (!empty($images) && is_array($images)) {
            return $images[0];
        }
    } catch (Exception $e) {
        // Silent fail
    }
    
    return false;
}

/**
 * Get single item line image by ID
 * @param  int $image_id Image ID
 * @return array|false
 */
function get_item_line_image_by_id($image_id)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_images';
    $table_name_no_prefix = 'item_line_images';
    
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            return false;
        }
        
        $CI->db->where('id', $image_id);
        $result = $CI->db->get($table_name_no_prefix)->row_array();
        
        return $result ? $result : false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Get item line image URL
 * @param  array $image_data Image data array
 * @param  boolean $thumb Whether to return thumbnail URL
 * @return string
 */
function get_item_line_image_url($image_data, $thumb = false)
{
    if (!$image_data || empty($image_data['file_name'])) {
        return '';
    }
    
    // Use direct file access - .htaccess now allows image files
    if ($thumb) {
        // Check if thumbnail exists, if not return full image
        $thumb_path = FCPATH . 'uploads/item_line_images/thumbs/' . $image_data['file_name'];
        if (file_exists($thumb_path)) {
            return base_url('uploads/item_line_images/thumbs/' . $image_data['file_name']);
        } else {
            // Thumbnail doesn't exist, return full image
            return base_url('uploads/item_line_images/' . $image_data['file_name']);
        }
    } else {
        return base_url('uploads/item_line_images/' . $image_data['file_name']);
    }
}

/**
 * Upload item line image(s)
 * @param  int $item_id Item ID
 * @param  mixed $files File data from $_FILES (can be single file or array)
 * @return array Array of uploaded image IDs
 */
function upload_item_line_images($item_id, $files, $type = 'item')
{
    $CI = &get_instance();
    $uploaded_ids = [];
    
    // Convert item_id to int
    $item_id = (int)($item_id ?: 0);
    
    // Validate and sanitize type
    $allowed_types = ['item', 'invoice', 'proposal', 'estimate'];
    $type = in_array($type, $allowed_types) ? $type : 'item';
    
    // Note: item_id can be 0 for new items - we'll still upload the images
    // They can be linked to the item later when the invoice is saved
    
    // Handle single file or multiple files
    if (!isset($files['tmp_name'])) {
        return $uploaded_ids;
    }
    
    // Convert single file to array format
    if (!is_array($files['tmp_name'])) {
        $files = [
            'name' => [$files['name']],
            'type' => [$files['type']],
            'tmp_name' => [$files['tmp_name']],
            'error' => [$files['error']],
            'size' => [$files['size']],
        ];
    }
    
    // Use proper directory separators for cross-platform compatibility
    $base_path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, FCPATH), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $upload_path = $base_path . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR;
    $thumbs_path = $base_path . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR;
    
    // Create directories if they don't exist
    if (!is_dir($upload_path)) {
        if (!mkdir($upload_path, 0755, true)) {
            return $uploaded_ids;
        }
        // Only create .htaccess on non-Windows systems
        if (DIRECTORY_SEPARATOR !== '\\') {
            $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
            $htaccess_content .= "    Order allow,deny\n";
            $htaccess_content .= "    Allow from all\n";
            $htaccess_content .= "</FilesMatch>\n";
            $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
            $htaccess_content .= "    Order deny,allow\n";
            $htaccess_content .= "    Deny from all\n";
            $htaccess_content .= "</FilesMatch>\n";
            file_put_contents($upload_path . '.htaccess', $htaccess_content);
        }
    }
    
    // Check if directory is writable
    if (!is_writable($upload_path)) {
        if (DIRECTORY_SEPARATOR === '\\') {
            @chmod($upload_path, 0755);
            if (!is_writable($upload_path)) {
                return $uploaded_ids;
            }
        } else {
            return $uploaded_ids;
        }
    }
    
    if (!is_dir($thumbs_path)) {
        if (mkdir($thumbs_path, 0755, true) && DIRECTORY_SEPARATOR !== '\\') {
            $htaccess_content = "<FilesMatch \"\\.(jpg|jpeg|png|gif|webp|JPG|JPEG|PNG|GIF|WEBP)$\">\n";
            $htaccess_content .= "    Order allow,deny\n";
            $htaccess_content .= "    Allow from all\n";
            $htaccess_content .= "</FilesMatch>\n";
            $htaccess_content .= "<FilesMatch \"\\.(php|php3|php4|php5|phtml|pl|py|jsp|asp|sh|cgi)$\">\n";
            $htaccess_content .= "    Order deny,allow\n";
            $htaccess_content .= "    Deny from all\n";
            $htaccess_content .= "</FilesMatch>\n";
            file_put_contents($thumbs_path . '.htaccess', $htaccess_content);
        }
    }
    
    // Check if table exists
    $table_name = db_prefix() . 'item_line_images';
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            return [];
        }
    } catch (Exception $e) {
        return [];
    }
    
    // Get current max display_order
    try {
        $CI->db->reset_query();
        $CI->db->select_max('display_order');
        $CI->db->where('item_id', $item_id);
        $result = $CI->db->get('item_line_images');
        $max_order = $result ? $result->row() : null;
        $display_order = ($max_order && isset($max_order->display_order) && $max_order->display_order !== null) ? ($max_order->display_order + 1) : 1;
    } catch (Exception $e) {
        $display_order = 1;
    }
    
    // Allowed file types
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $max_size = 100 * 1024 * 1024; // 100MB
    
    foreach ($files['tmp_name'] as $index => $tmp_name) {
        if (empty($tmp_name)) {
            continue;
        }
        
        $file_name_original = isset($files['name'][$index]) ? $files['name'][$index] : 'unknown';
        
        // Check for upload errors
        if (!isset($files['error'][$index]) || $files['error'][$index] !== UPLOAD_ERR_OK) {
            continue;
        }
        
        // Validate file type
        if (!isset($files['type'][$index]) || !in_array($files['type'][$index], $allowed_types)) {
            continue;
        }
        
        // Validate file size
        if (!isset($files['size'][$index]) || $files['size'][$index] > $max_size) {
            continue;
        }
        
        // Generate unique filename
        $file_extension = pathinfo($file_name_original, PATHINFO_EXTENSION);
        $file_name = 'item_' . $item_id . '_' . app_generate_hash() . '.' . $file_extension;
        $file_path = $upload_path . $file_name;
        
        // Check if source file exists
        if (!file_exists($tmp_name)) {
            continue;
        }
        
        // Move uploaded file
        if (!move_uploaded_file($tmp_name, $file_path) || !file_exists($file_path)) {
            continue;
        }
        
        // Create thumbnail
        if (function_exists('create_img_thumb')) {
            try {
                create_img_thumb($upload_path, $file_name);
            } catch (Exception $e) {
                // Thumbnail creation failed, but continue with upload
            }
        }
        
        // Insert into database
        $insert_data = [
            'item_id' => (int) $item_id,
            'type' => $type,
            'file_name' => $file_name,
            'original_name' => $file_name_original,
            'file_size' => (int) $files['size'][$index],
            'file_type' => $files['type'][$index],
            'display_order' => (int) $display_order,
            'date_created' => date('Y-m-d H:i:s'),
        ];
        
        // Handle created_by field
        if (function_exists('get_staff_user_id')) {
            $staff_id = get_staff_user_id();
            if ($staff_id) {
                $insert_data['created_by'] = (int) $staff_id;
            }
        }
        
        try {
            $CI->db->reset_query();
            $CI->db->insert($table_name, $insert_data);
            $insert_id = $CI->db->insert_id();
            
            if ($insert_id > 0) {
                $uploaded_ids[] = $insert_id;
                $display_order++;
            } else {
                // Insert failed - delete uploaded file
                if (file_exists($file_path)) {
                    @unlink($file_path);
                }
            }
        } catch (Exception $e) {
            // Insert failed - delete uploaded file
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
        }
    }
    
    return $uploaded_ids;
}

/**
 * Delete item line image
 * @param  int $image_id Image ID
 * @return boolean
 */
function delete_item_line_image($image_id)
{
    $CI = &get_instance();
    
    // Get image data
    $image = get_item_line_image_by_id($image_id);
    
    if ($image) {
        // Use proper directory separators for cross-platform compatibility
        $file_path = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR . $image['file_name'];
        $thumb_path = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR . $image['file_name'];
        
        // Normalize paths
        $file_path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file_path);
        $thumb_path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $thumb_path);
        
        // Delete files
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        if (file_exists($thumb_path)) {
            unlink($thumb_path);
        }
        
        // Delete from database (use unprefixed name for query builder)
        $CI->db->where('id', $image_id);
        $CI->db->delete('item_line_images');
        
        return true;
    }
    
    return false;
}

/**
 * Delete all images for an item
 * @param  int $item_id Item ID
 * @return boolean
 */
function delete_all_item_line_images($item_id)
{
    $CI = &get_instance();
    
    $images = get_item_line_images($item_id);
    
    foreach ($images as $image) {
        delete_item_line_image($image['id']);
    }
    
    return true;
}

/**
 * Update image display order
 * @param  int $image_id Image ID
 * @param  int $order New display order
 * @return boolean
 */
function update_item_line_image_order($image_id, $order)
{
    $CI = &get_instance();
    
    $CI->db->where('id', $image_id);
    $CI->db->update('item_line_images', [
        'display_order' => (int) $order,
    ]);
    
    return $CI->db->affected_rows() > 0;
}

/**
 * Render images for item in view/PDF
 * @param  int $item_id Item ID
 * @param  string $format 'html' or 'pdf'
 * @return string HTML/PDF content
 */
function render_item_line_images($item_id, $format = 'html')
{
    $images = get_item_line_images($item_id);
    
    if (empty($images)) {
        return '';
    }
    
    $output = '';
    
    if ($format === 'html') {
        $output .= '<div class="item-line-images" style="margin-top: 10px;">';
        foreach ($images as $image) {
            $image_url = get_item_line_image_url($image);
            $thumb_url = get_item_line_image_url($image, true);
            $output .= '<div class="item-line-image-item" style="display: inline-block; margin: 2px;">';
            $output .= '<a href="' . $image_url . '" target="_blank" data-lightbox="item-images-' . $item_id . '">';
            $output .= '<img src="' . ($thumb_url ?: $image_url) . '" alt="' . htmlspecialchars($image['original_name']) . '" class="item-line-thumbnail" style="width: 60px; height: 60px; object-fit: cover; border: 1px solid #ddd; border-radius: 4px; cursor: pointer;">';
            $output .= '</a>';
            $output .= '</div>';
        }
        $output .= '</div>';
    } else {
        // PDF format - use thumbnails for PDF to reduce base64 size
        // Use table structure to ensure images stay in one line
        $output .= '<table cellpadding="0" cellspacing="5" border="0" style="display: inline-table; margin: 5px 0;"><tr>';
        
        foreach ($images as $image) {
            $thumb_path = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR . 'thumbs' . DIRECTORY_SEPARATOR . $image['file_name'];
            $thumb_path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $thumb_path);
            
            $image_path = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'item_line_images' . DIRECTORY_SEPARATOR . $image['file_name'];
            $image_path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $image_path);
            
            $use_path = file_exists($thumb_path) ? $thumb_path : $image_path;
            
            if (file_exists($use_path)) {
                $image_data = file_get_contents($use_path);
                $image_base64 = base64_encode($image_data);
                $img_src = '@' . $image_base64;
                
                $output .= '<td style="padding: 3px; vertical-align: middle; text-align: center;">';
                $output .= '<img src="' . $img_src . '" style="width: 80px; height: 80px; object-fit: contain; border: 3px solid #333333; border-radius: 4px; background-color: #f9f9f9; padding: 2px; box-shadow: 0 1px 3px rgba(0,0,0,0.2);">';
                $output .= '</td>';
            } else {
                // Fallback: try using URL if file doesn't exist
                $image_url = get_item_line_image_url($image);
                if ($image_url) {
                    $output .= '<td style="padding: 3px; vertical-align: middle; text-align: center;">';
                    $output .= '<img src="' . htmlspecialchars($image_url) . '" style="width: 80px; height: 80px; object-fit: contain; border: 3px solid #333333; border-radius: 4px; background-color: #f9f9f9; padding: 2px; box-shadow: 0 1px 3px rgba(0,0,0,0.2);">';
                    $output .= '</td>';
                }
            }
        }
        
        $output .= '</tr></table>';
    }
    
    return $output;
}

/**
 * Get coupon by code
 * @param  string $code Coupon code
 * @return array|false
 */
function get_coupon_by_code($code)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    try {
        $CI->db->where('code', $code);
        $result = $CI->db->get($table_name)->row_array();
        return $result ? $result : false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Get coupon by ID
 * @param  int $coupon_id Coupon ID
 * @return array|false
 */
function get_coupon_by_id($coupon_id)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    try {
        $CI->db->where('id', $coupon_id);
        $result = $CI->db->get($table_name)->row_array();
        return $result ? $result : false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Validate coupon
 * @param  string $code Coupon code
 * @param  float $subtotal Subtotal amount
 * @return array ['valid' => bool, 'message' => string, 'coupon' => array|null]
 */
function validate_coupon($code, $subtotal = 0)
{
    $CI = &get_instance();
    
    if (empty($code)) {
        return ['valid' => false, 'message' => _l('coupon_code_required'), 'coupon' => null];
    }
    
    $coupon = get_coupon_by_code(strtoupper(trim($code)));
    
    if (!$coupon) {
        return ['valid' => false, 'message' => _l('coupon_invalid_code'), 'coupon' => null];
    }
    
    // Check if coupon is active
    if (!$coupon['active']) {
        return ['valid' => false, 'message' => _l('coupon_not_active'), 'coupon' => null];
    }
    
    // Check validity dates
    $today = date('Y-m-d');
    if (!empty($coupon['valid_from']) && $coupon['valid_from'] > $today) {
        return ['valid' => false, 'message' => _l('coupon_not_yet_valid'), 'coupon' => null];
    }
    
    if (!empty($coupon['valid_until']) && $coupon['valid_until'] < $today) {
        return ['valid' => false, 'message' => _l('coupon_expired'), 'coupon' => null];
    }
    
    // Check minimum amount
    if (!empty($coupon['min_amount']) && $subtotal < $coupon['min_amount']) {
        // Get base currency for formatting
        $CI->load->model('currencies_model');
        $base_currency = $CI->currencies_model->get_base_currency();
        $formatted_amount = app_format_money($coupon['min_amount'], $base_currency);
        return [
            'valid' => false, 
            'message' => sprintf(_l('coupon_min_amount_required'), $formatted_amount), 
            'coupon' => null
        ];
    }
    
    // Check max uses
    if (!empty($coupon['max_uses']) && $coupon['used_count'] >= $coupon['max_uses']) {
        return ['valid' => false, 'message' => _l('coupon_usage_limit_reached'), 'coupon' => null];
    }
    
    return ['valid' => true, 'message' => _l('coupon_applied_successfully'), 'coupon' => $coupon];
}

/**
 * Calculate coupon discount amount
 * @param  array $coupon Coupon data
 * @param  float $subtotal Subtotal amount
 * @return float Discount amount
 */
function calculate_coupon_discount($coupon, $subtotal)
{
    if (!$coupon || empty($coupon['discount_value'])) {
        return 0;
    }
    
    $discount = 0;
    
    if ($coupon['discount_type'] === 'percent') {
        $discount = ($subtotal * $coupon['discount_value']) / 100;
    } else {
        // Fixed amount
        $discount = $coupon['discount_value'];
        // Don't allow discount to exceed subtotal
        if ($discount > $subtotal) {
            $discount = $subtotal;
        }
    }
    
    return round($discount, get_decimal_places());
}

/**
 * Apply coupon to invoice/proposal/estimate
 * Prefixed to avoid collision with SaaS helper apply_coupon().
 *
 * @param  string $code Coupon code
 * @param  int $rel_id Invoice/Proposal/Estimate ID
 * @param  string $rel_type 'invoice', 'proposal', or 'estimate'
 * @param  float $subtotal Subtotal amount
 * @return array ['success' => bool, 'message' => string, 'discount' => float]
 */
function item_line_apply_coupon($code, $rel_id, $rel_type, $subtotal)
{
    $CI = &get_instance();
    
    // Validate coupon
    $validation = validate_coupon($code, $subtotal);
    if (!$validation['valid']) {
        return ['success' => false, 'message' => $validation['message'], 'discount' => 0];
    }
    
    $coupon = $validation['coupon'];
    
    // Calculate discount
    $discount_amount = calculate_coupon_discount($coupon, $subtotal);
    
    // Update invoice/proposal/estimate
    $table_name = db_prefix() . $rel_type . 's';
    
    // Check if coupon_code column exists
    $column_exists = false;
    try {
        $columns = $CI->db->list_fields($table_name);
        if (is_array($columns)) {
            $column_exists = in_array('coupon_code', $columns);
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image: Error checking columns in ' . $table_name . ' - ' . $e->getMessage());
    }
    
    if ($column_exists) {
        $CI->db->where('id', $rel_id);
        $CI->db->update($table_name, [
            'coupon_code' => $coupon['code'],
            'coupon_discount' => $discount_amount
        ]);
    } else {
        // Column doesn't exist, log error but don't fail
        log_activity('Item Line Discount and Image: coupon_code column does not exist in ' . $table_name);
    }
    
    // Record usage
    $usage_table = db_prefix() . 'item_line_coupon_usage';
    $CI->db->insert($usage_table, [
        'coupon_id' => $coupon['id'],
        'rel_id' => $rel_id,
        'rel_type' => $rel_type,
        'discount_amount' => $discount_amount,
        'used_by' => get_staff_user_id() ?: null,
        'date_used' => date('Y-m-d H:i:s')
    ]);
    
    // Increment used count
    $coupons_table = db_prefix() . 'item_line_coupons';
    $CI->db->where('id', $coupon['id']);
    $CI->db->set('used_count', 'used_count + 1', false);
    $CI->db->update($coupons_table);
    
    return [
        'success' => true, 
        'message' => _l('coupon_applied_successfully'), 
        'discount' => $discount_amount,
        'coupon' => $coupon
    ];
}

/**
 * Remove coupon from invoice/proposal/estimate
 * @param  int $rel_id Invoice/Proposal/Estimate ID
 * @param  string $rel_type 'invoice', 'proposal', or 'estimate'
 * @return bool
 */
function remove_coupon($rel_id, $rel_type)
{
    $CI = &get_instance();
    $table_name = db_prefix() . $rel_type . 's';
    
    $CI->db->where('id', $rel_id);
    $CI->db->update($table_name, [
        'coupon_code' => null,
        'coupon_discount' => 0
    ]);
    
    return true;
}

/**
 * Get all coupons
 * @param  array $filters Optional filters
 * @return array
 */
function get_all_coupons($filters = [])
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    // Check if table exists
    try {
        $table_check = $CI->db->query("SHOW TABLES LIKE '" . $CI->db->escape_str($table_name) . "'");
        if (!$table_check || $table_check->num_rows() == 0) {
            // Table doesn't exist, return empty array
            return [];
        }
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image: Error checking coupons table - ' . $e->getMessage());
        return [];
    }
    
    try {
        if (isset($filters['active'])) {
            $CI->db->where('active', $filters['active']);
        }
        
        if (isset($filters['search'])) {
            $CI->db->group_start();
            $CI->db->like('code', $filters['search']);
            $CI->db->or_like('description', $filters['search']);
            $CI->db->group_end();
        }
        
        $CI->db->order_by('date_created', 'DESC');
        
        $result = $CI->db->get($table_name);
        if ($result) {
            return $result->result_array();
        }
        return [];
    } catch (Exception $e) {
        log_activity('Item Line Discount and Image: Error getting coupons - ' . $e->getMessage());
        return [];
    }
}

/**
 * Create coupon
 * @param  array $data Coupon data
 * @return int|false Coupon ID or false on failure
 */
function create_coupon($data)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    // Normalize code to uppercase
    if (isset($data['code'])) {
        $data['code'] = strtoupper(trim($data['code']));
    }
    
    // Set defaults
    $data['date_created'] = date('Y-m-d H:i:s');
    if (!isset($data['created_by']) && function_exists('get_staff_user_id')) {
        $data['created_by'] = get_staff_user_id();
    }
    
    if ($CI->db->insert($table_name, $data)) {
        return $CI->db->insert_id();
    }
    
    return false;
}

/**
 * Update coupon
 * @param  int $coupon_id Coupon ID
 * @param  array $data Coupon data
 * @return bool
 */
function update_coupon($coupon_id, $data)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    // Normalize code to uppercase
    if (isset($data['code'])) {
        $data['code'] = strtoupper(trim($data['code']));
    }
    
    $CI->db->where('id', $coupon_id);
    return $CI->db->update($table_name, $data);
}

/**
 * Delete coupon
 * @param  int $coupon_id Coupon ID
 * @return bool
 */
function delete_coupon($coupon_id)
{
    $CI = &get_instance();
    $table_name = db_prefix() . 'item_line_coupons';
    
    $CI->db->where('id', $coupon_id);
    return $CI->db->delete($table_name);
}


