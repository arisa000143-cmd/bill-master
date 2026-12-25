<?php

declare(strict_types=1);

namespace BillMaster\Controllers;

use BillMaster\Core\Database;
use BillMaster\Core\Request;
use BillMaster\Core\Response;
use BillMaster\Services\AuditService;
use BillMaster\Services\AuthService;
use BillMaster\Validation\Validator;

final class ProductController
{
    public function index(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $pg = $request->pagination();
        $search = trim((string) ($request->query('search') ?? ''));
        $lowStock = $request->query('low_stock') === '1';

        $where = 'p.business_id = :bid AND p.is_active = 1';
        $params = ['bid' => $businessId];

        if ($search !== '') {
            $where .= ' AND (p.name LIKE :s OR p.sku LIKE :s OR p.barcode LIKE :s OR p.imei_serial LIKE :s OR p.hsn_sac LIKE :s)';
            $params['s'] = '%' . $search . '%';
        }
        if ($lowStock) {
            $where .= " AND p.item_type = 'product' AND p.current_stock <= p.low_stock_threshold";
        }

        $pdo = Database::connection();
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT p.*, pc.name AS category_name
            FROM products p
            LEFT JOIN product_categories pc ON pc.id = p.category_id AND pc.business_id = p.business_id
            WHERE {$where}
            ORDER BY p.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $pg['per_page'], \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pg['offset'], \PDO::PARAM_INT);
        $stmt->execute();

        return Response::paginated($stmt->fetchAll(), $total, $pg['page'], $pg['per_page']);
    }

    public function store(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'name' => 'required|min:1|max:190',
            'item_type' => 'in:product,service',
            'purchase_price' => 'numeric',
            'selling_price' => 'required|numeric',
            'gst_rate' => 'numeric',
            'opening_stock' => 'numeric',
            'low_stock_threshold' => 'numeric',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $businessId = (int) $request->business['id'];
        $pdo = Database::connection();
        $itemType = ($data['item_type'] ?? 'product') === 'service' ? 'service' : 'product';
        $openingStock = $itemType === 'service' ? '0.000' : number_format((float) ($data['opening_stock'] ?? 0), 3, '.', '');

        Database::beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO products
                (business_id, category_id, item_type, name, sku, barcode, imei_serial, hsn_sac, unit, purchase_price, selling_price, gst_rate, opening_stock, current_stock, low_stock_threshold, is_active)
                VALUES
                (:bid, :cat_id, :item_type, :name, :sku, :barcode, :imei, :hsn_sac, :unit, :purchase_price, :selling_price, :gst_rate, :opening_stock, :current_stock, :low_stock, 1)
            ');
            $stmt->execute([
                'bid' => $businessId,
                'cat_id' => !empty($data['category_id']) ? (int) $data['category_id'] : null,
                'item_type' => $itemType,
                'name' => Validator::sanitizeString((string) $data['name']),
                'sku' => isset($data['sku']) ? Validator::sanitizeString((string) $data['sku']) : null,
                'barcode' => isset($data['barcode']) ? Validator::sanitizeString((string) $data['barcode']) : null,
                'imei' => isset($data['imei_serial']) ? Validator::sanitizeString((string) $data['imei_serial']) : null,
                'hsn_sac' => isset($data['hsn_sac']) ? Validator::sanitizeString((string) $data['hsn_sac']) : null,
                'unit' => Validator::sanitizeString((string) ($data['unit'] ?? ($itemType === 'service' ? 'SRV' : 'PCS'))) ?: 'PCS',
                'purchase_price' => number_format((float) ($data['purchase_price'] ?? 0), 2, '.', ''),
                'selling_price' => number_format((float) $data['selling_price'], 2, '.', ''),
                'gst_rate' => number_format((float) ($data['gst_rate'] ?? 0), 2, '.', ''),
                'opening_stock' => $openingStock,
                'current_stock' => $openingStock,
                'low_stock' => number_format((float) ($data['low_stock_threshold'] ?? 5), 3, '.', ''),
            ]);
            $productId = (int) $pdo->lastInsertId();

            if ($itemType === 'product' && (float) $openingStock > 0) {
                $pdo->prepare("
                    INSERT INTO stock_movements (business_id, product_id, movement_type, quantity_delta, balance_after, reference_type, reference_id, notes, created_by)
                    VALUES (:bid, :pid, 'opening', :delta, :bal, 'product', :ref_id, 'Opening stock', :uid)
                ")->execute([
                    'bid' => $businessId,
                    'pid' => $productId,
                    'delta' => $openingStock,
                    'bal' => $openingStock,
                    'ref_id' => $productId,
                    'uid' => $request->user['id'],
                ]);
            }

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        $row = $pdo->prepare('SELECT * FROM products WHERE id = :id AND business_id = :bid');
        $row->execute(['id' => $productId, 'bid' => $businessId]);
        return Response::success($row->fetch(), 'Product created.', 201);
    }

    public function update(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $productId = (int) $request->param('id');

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id AND business_id = :bid AND is_active = 1 LIMIT 1');
        $stmt->execute(['id' => $productId, 'bid' => $businessId]);
        $product = $stmt->fetch();

        if (!$product) {
            return Response::error('Product not found.', 404, 'not_found');
        }

        $data = $request->all();
        $pdo->prepare('
            UPDATE products
            SET category_id = :cat_id,
                item_type = :item_type,
                name = :name,
                sku = :sku,
                barcode = :barcode,
                imei_serial = :imei,
                hsn_sac = :hsn_sac,
                unit = :unit,
                purchase_price = :purchase_price,
                selling_price = :selling_price,
                gst_rate = :gst_rate,
                low_stock_threshold = :low_stock
            WHERE id = :id AND business_id = :bid
        ')->execute([
            'cat_id' => array_key_exists('category_id', $data) ? ($data['category_id'] ? (int) $data['category_id'] : null) : $product['category_id'],
            'item_type' => isset($data['item_type']) && $data['item_type'] === 'service' ? 'service' : ($product['item_type'] ?? 'product'),
            'name' => isset($data['name']) ? Validator::sanitizeString((string) $data['name']) : $product['name'],
            'sku' => array_key_exists('sku', $data) ? Validator::sanitizeString((string) $data['sku']) : $product['sku'],
            'barcode' => array_key_exists('barcode', $data) ? Validator::sanitizeString((string) $data['barcode']) : $product['barcode'],
            'imei' => array_key_exists('imei_serial', $data) ? Validator::sanitizeString((string) $data['imei_serial']) : ($product['imei_serial'] ?? null),
            'hsn_sac' => array_key_exists('hsn_sac', $data) ? Validator::sanitizeString((string) $data['hsn_sac']) : $product['hsn_sac'],
            'unit' => isset($data['unit']) ? Validator::sanitizeString((string) $data['unit']) : $product['unit'],
            'purchase_price' => isset($data['purchase_price']) ? number_format((float) $data['purchase_price'], 2, '.', '') : $product['purchase_price'],
            'selling_price' => isset($data['selling_price']) ? number_format((float) $data['selling_price'], 2, '.', '') : $product['selling_price'],
            'gst_rate' => isset($data['gst_rate']) ? number_format((float) $data['gst_rate'], 2, '.', '') : $product['gst_rate'],
            'low_stock' => isset($data['low_stock_threshold']) ? number_format((float) $data['low_stock_threshold'], 3, '.', '') : $product['low_stock_threshold'],
            'id' => $productId,
            'bid' => $businessId,
        ]);

        $updated = $pdo->prepare('SELECT * FROM products WHERE id = :id AND business_id = :bid');
        $updated->execute(['id' => $productId, 'bid' => $businessId]);
        return Response::success($updated->fetch(), 'Product updated.');
    }

    public function destroy(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $productId = (int) $request->param('id');
        $pdo = Database::connection();
        $stmt = $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = :id AND business_id = :bid');
        $stmt->execute(['id' => $productId, 'bid' => $businessId]);
        if ($stmt->rowCount() === 0) {
            return Response::error('Product not found.', 404, 'not_found');
        }
        return Response::success(null, 'Product deleted.');
    }

    public function adjustStock(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'type' => 'required|in:adjustment_in,adjustment_out',
            'quantity' => 'required|numeric',
        ]);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }

        $qty = (float) $data['quantity'];
        if ($qty <= 0) {
            return Response::error('Adjustment quantity must be greater than zero.', 422, 'validation_error');
        }

        $businessId = (int) $request->business['id'];
        $productId = (int) $request->param('id');
        $pdo = Database::connection();

        Database::beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id AND business_id = :bid AND is_active = 1 LIMIT 1');
            $stmt->execute(['id' => $productId, 'bid' => $businessId]);
            $product = $stmt->fetch();
            if (!$product) {
                Database::rollBack();
                return Response::error('Product not found.', 404, 'not_found');
            }

            $delta = $data['type'] === 'adjustment_in' ? $qty : -$qty;
            $newStock = (float) $product['current_stock'] + $delta;
            if ($newStock < 0) {
                Database::rollBack();
                return Response::error('Insufficient stock for adjustment.', 422, 'insufficient_stock');
            }

            $pdo->prepare('UPDATE products SET current_stock = :stock WHERE id = :id AND business_id = :bid')
                ->execute(['stock' => number_format($newStock, 3, '.', ''), 'id' => $productId, 'bid' => $businessId]);

            $pdo->prepare('
                INSERT INTO stock_movements (business_id, product_id, movement_type, quantity_delta, balance_after, reference_type, notes, created_by)
                VALUES (:bid, :pid, :type, :delta, :bal, :ref_type, :notes, :uid)
            ')->execute([
                'bid' => $businessId,
                'pid' => $productId,
                'type' => $data['type'],
                'delta' => number_format($delta, 3, '.', ''),
                'bal' => number_format($newStock, 3, '.', ''),
                'ref_type' => 'manual_adjustment',
                'notes' => isset($data['notes']) ? Validator::sanitizeString((string) $data['notes']) : 'Manual stock adjustment',
                'uid' => $request->user['id'],
            ]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        AuditService::log('product.stock_adjust', $request->user['id'], $businessId, 'product', (string) $productId, $data, $request->ip(), $request->userAgent());
        return Response::success(['product_id' => $productId, 'current_stock' => number_format($newStock, 3, '.', '')], 'Stock adjusted.');
    }

    public function stockHistory(Request $request): Response
    {
        $businessId = (int) $request->business['id'];
        $productId = $request->param('id');
        $pdo = Database::connection();

        if ($productId !== null) {
            $stmt = $pdo->prepare('
                SELECT sm.*, p.name AS product_name
                FROM stock_movements sm
                INNER JOIN products p ON p.id = sm.product_id
                WHERE sm.business_id = :bid AND sm.product_id = :pid
                ORDER BY sm.id DESC LIMIT 100
            ');
            $stmt->execute(['bid' => $businessId, 'pid' => (int) $productId]);
        } else {
            $stmt = $pdo->prepare('
                SELECT sm.*, p.name AS product_name
                FROM stock_movements sm
                INNER JOIN products p ON p.id = sm.product_id
                WHERE sm.business_id = :bid
                ORDER BY sm.id DESC LIMIT 100
            ');
            $stmt->execute(['bid' => $businessId]);
        }

        return Response::success($stmt->fetchAll(), 'Stock history fetched.');
    }

    public function categories(Request $request): Response
    {
        $stmt = Database::connection()->prepare('SELECT * FROM product_categories WHERE business_id = :bid ORDER BY name ASC');
        $stmt->execute(['bid' => $request->business['id']]);
        return Response::success($stmt->fetchAll(), 'Categories fetched.');
    }

    public function storeCategory(Request $request): Response
    {
        $data = $request->all();
        $errors = Validator::validate($data, ['name' => 'required|min:1|max:120']);
        if ($errors !== []) {
            return Response::error('Validation failed.', 422, 'validation_error', $errors);
        }
        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO product_categories (business_id, name, description) VALUES (:bid, :name, :desc)');
        $stmt->execute([
            'bid' => $request->business['id'],
            'name' => Validator::sanitizeString((string) $data['name']),
            'desc' => isset($data['description']) ? Validator::sanitizeString((string) $data['description']) : null,
        ]);
        return Response::success(['id' => (int) $pdo->lastInsertId(), 'name' => $data['name']], 'Category created.', 201);
    }
}
