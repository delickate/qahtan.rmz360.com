<?php

namespace App\Erp\Services;

use App\Erp\AppError;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\TaxEngine;

/** Product catalogue - coded inventory for divisions D, M, W, C, L (port of main/services/products.js). */
class Products
{
    const COLUMNS = ['code', 'division_code', 'description', 'cost_centre_id', 'category', 'brand', 'product_type', 'item_condition', 'is_object_of_art', 'metal_type_id', 'purity',
        'gross_wt', 'net_wt', 'stone_wt', 'diamond_wt', 'colorstone_wt', 'carat_wt', 'pcs', 'certificate_no', 'laboratory', 'certificate_date', 'serial_no', 'model_no', 'purchase_date',
        'supplier_id', 'purchase_invoice_no', 'cost', 'tag_description', 'tag_amount', 'selling_amount', 'tag_price', 'branch_id', 'location_id', 'expected_return_date', 'picture_path', 'barcode', 'remarks'];

    /** Salespeople see tag and selling prices only (questionnaire Q115). */
    const COST_FIELDS = ['cost', 'bal_cost'];

    const LOCKED_AFTER_STOCK = ['code', 'division_code', 'cost', 'supplier_id', 'purchase_date', 'purchase_invoice_no', 'branch_id'];

    private static ?array $layouts = null;

    public static function layouts(): array
    {
        if (self::$layouts === null) {
            self::$layouts = json_decode(file_get_contents(resource_path('erp/product-layouts.json')), true);
        }

        return self::$layouts;
    }

    public static function meta(array $ctx, string $division): array
    {
        Core::requirePerm($ctx, 'products.view');
        $L = self::layouts()[$division] ?? null;
        Core::assert($L, 'Unknown division '.$division);
        $sections = array_map(fn ($s) => ['title' => $s[0], 'fields' => $s[1]], $L['sections']);
        $custom = Db::query('SELECT * FROM custom_fields WHERE division_code=? AND is_active=1 ORDER BY sort_order', [$division]);
        if ($custom) {
            $sections[] = ['title' => 'Additional Fields', 'fields' => array_map(fn ($c) => ['name' => $c['field_key'], 'label' => $c['label'], 'type' => $c['field_type'], 'attr' => true,
                'options' => $c['field_type'] === 'select' ? array_map(fn ($o) => ['value' => trim($o), 'label' => trim($o)], explode(',', (string) $c['options'])) : null], $custom)];
        }

        return ['division' => $division, 'title' => $L['title'], 'sections' => $sections];
    }

    private static function parse(?array $p): ?array
    {
        if ($p) {
            $p['attrs'] = Db::json($p['attrs'] ?? null) ?: (object) [];
        }

        return $p;
    }

    /** Removes cost figures for users who may not see them. */
    public static function hideCost(array $ctx, ?array $p): ?array
    {
        if ($p && ! Core::hasPerm($ctx, 'cost.view')) {
            foreach (self::COST_FIELDS as $k) {
                if (array_key_exists($k, $p)) {
                    $p[$k] = null;
                }
            }
        }

        return $p;
    }

    public static function list(array $ctx, array $f = []): array
    {
        Core::requirePerm($ctx, 'products.view');
        $w = ['1=1'];
        $p = [];
        if (! empty($f['division'])) {
            $w[] = 'p.division_code=?';
            $p[] = $f['division'];
        }
        if (! empty($f['divisions'])) {
            $w[] = 'p.division_code IN ('.Db::in($f['divisions']).')';
            array_push($p, ...$f['divisions']);
        }
        if (! empty($f['status'])) {
            if (is_array($f['status'])) {
                $w[] = 'p.status IN ('.Db::in($f['status']).')';
                array_push($p, ...$f['status']);
            } else {
                $w[] = 'p.status=?';
                $p[] = $f['status'];
            }
        }
        foreach (['branch_id', 'consignee_id', 'ownership', 'supplier_id'] as $k) {
            if (! empty($f[$k])) {
                $w[] = "p.$k=?";
                $p[] = $f[$k];
            }
        }
        if (! empty($f['search'])) {
            $s = '%'.$f['search'].'%';
            $w[] = '(p.code LIKE ? OR p.barcode LIKE ? OR p.description LIKE ? OR p.tag_description LIKE ? OR p.certificate_no LIKE ? OR p.serial_no LIKE ? OR p.model_no LIKE ? OR p.purchase_invoice_no LIKE ? OR p.brand LIKE ? OR p.category LIKE ? OR CAST(p.attrs AS CHAR) LIKE ?)';
            array_push($p, ...array_fill(0, 11, $s));
        }
        $limit = min((int) ($f['limit'] ?? 1000) ?: 1000, 20000);
        $rows = Db::query('SELECT p.id, p.code, p.division_code, p.description, p.category, p.brand, p.status, p.ownership, p.item_condition, p.gross_wt, p.net_wt, p.carat_wt, p.pcs, p.purity,
            p.cost, p.tag_price, p.selling_amount, p.tag_amount, p.certificate_no, p.laboratory, p.serial_no, p.model_no, p.picture_path, p.barcode, p.purchase_date, p.attrs,
            b.code branch_code, s.name supplier_name, c.name consignee_name, l.name location_name, mt.name metal_name
            FROM products p LEFT JOIN branches b ON b.id=p.branch_id LEFT JOIN parties s ON s.id=p.supplier_id LEFT JOIN parties c ON c.id=p.consignee_id
            LEFT JOIN locations l ON l.id=p.location_id LEFT JOIN metal_types mt ON mt.id=p.metal_type_id
            WHERE '.implode(' AND ', $w)." ORDER BY p.id DESC LIMIT $limit", $p);

        return array_map(fn ($r) => self::hideCost($ctx, self::parse($r)), $rows);
    }

    public static function get(array $ctx, int $id): array
    {
        Core::requirePerm($ctx, 'products.view');
        $p = self::parse(Db::one('SELECT * FROM products WHERE id=?', [$id]));
        Core::assert($p, 'Product not found');
        $p['attachments'] = Db::query('SELECT * FROM product_attachments WHERE product_id=? ORDER BY id', [$id]);
        $p['picture_resolved'] = self::resolvePicture($p);

        return self::hideCost($ctx, $p);
    }

    public static function findByCode(array $ctx, $code): ?array
    {
        Core::requirePerm($ctx, 'products.view');
        $c = trim((string) $code);
        if ($c === '') {
            return null;
        }
        $p = self::parse(Db::one('SELECT p.*, b.code branch_code, mt.name metal_name FROM products p LEFT JOIN branches b ON b.id=p.branch_id LEFT JOIN metal_types mt ON mt.id=p.metal_type_id
            WHERE p.code=? OR p.barcode=? OR p.serial_no=? OR p.certificate_no=? LIMIT 1', [$c, $c, $c, $c]));
        if (! $p) {
            return null;
        }
        $b = Db::one('SELECT COALESCE(SUM(direction*pcs),0) pcs, COALESCE(SUM(direction*carat),0) carat, COALESCE(SUM(direction*weight),0) weight FROM stock_movements WHERE product_id=? AND reversed=0', [$p['id']]);
        $p['balance'] = ['pcs' => Core::r3($b['pcs']), 'carat' => Core::r3($b['carat']), 'weight' => Core::r3($b['weight'])];
        $p['picture_resolved'] = self::resolvePicture($p);

        return self::hideCost($ctx, $p);
    }

    public static function resolvePicture(array $p): ?string
    {
        if (! empty($p['picture_path']) && is_file($p['picture_path'])) {
            return $p['picture_path'];
        }
        $drive = Core::setting('picture_drive', '');
        if (! $drive) {
            return null;
        }
        foreach (['.jpg', '.jpeg', '.png', '.bmp', '.JPG', '.JPEG', '.PNG', '.BMP', '.webp'] as $ext) {
            $f = rtrim($drive, '\\/').DIRECTORY_SEPARATOR.$p['code'].$ext;
            if (is_file($f)) {
                return $f;
            }
        }

        return null;
    }

    public static function save(array $ctx, array $data): array
    {
        Core::requirePerm($ctx, 'products.edit');
        $division = $data['division_code'] ?? '';
        Core::assert(isset(self::layouts()[$division]), 'Select a valid division');
        $code = trim((string) ($data['code'] ?? ''));
        Core::assert($code !== '', 'Product code is required');
        if (! preg_match('/^[A-Za-z0-9\-_\/.]+$/', $code)) {
            throw new AppError('Product code may contain letters, digits and - _ / . only');
        }
        $meta = self::meta($ctx, $division);
        $attrFields = [];
        foreach ($meta['sections'] as $s) {
            foreach ($s['fields'] as $f) {
                if (! empty($f['attr'])) {
                    $attrFields[] = $f['name'];
                }
            }
        }

        return Db::tx(function () use ($ctx, $data, $division, $code, $attrFields) {
            $existing = ! empty($data['id']) ? self::parse(Db::one('SELECT * FROM products WHERE id=? FOR UPDATE', [$data['id']])) : null;
            if (Db::one('SELECT id FROM products WHERE code=? AND id<>?', [$code, $data['id'] ?? 0])) {
                throw new AppError("Product code $code already exists. Duplicate codes are not allowed.", 'DUPLICATE');
            }
            if ($division === 'W' && ! empty($data['serial_no'])) {
                $ds = Db::one("SELECT code FROM products WHERE serial_no=? AND division_code='W' AND id<>? AND status NOT IN ('dismantled')", [$data['serial_no'], $data['id'] ?? 0]);
                if ($ds && empty($data['allow_duplicate_serial'])) {
                    throw new AppError("Serial number {$data['serial_no']} already exists on code {$ds['code']}", 'DUPLICATE_SERIAL');
                }
            }
            $row = [];
            foreach (self::COLUMNS as $k) {
                if (array_key_exists($k, $data)) {
                    $row[$k] = $data[$k] === '' ? null : $data[$k];
                }
            }
            if (! Core::hasPerm($ctx, 'cost.view')) {
                unset($row['cost']);
            }
            $row['code'] = $code;
            $row['division_code'] = $division;
            if (array_key_exists('is_object_of_art', $row)) {
                $row['is_object_of_art'] = $row['is_object_of_art'] ? 1 : 0;
            }
            if (! empty($row['purity'])) {
                $row['purity'] = TaxEngine::normPurity($row['purity']);
            }
            $attrs = $existing ? (array) $existing['attrs'] : [];
            foreach ($attrFields as $k) {
                if (array_key_exists($k, $data)) {
                    $attrs[$k] = $data[$k];
                }
            }
            if (! empty($data['attrs']) && is_array($data['attrs'])) {
                $attrs = array_merge($attrs, $data['attrs']);
            }
            $row['attrs'] = json_encode((object) $attrs, JSON_UNESCAPED_UNICODE);
            if (empty($row['barcode'])) {
                $row['barcode'] = $code;
            }
            if ($existing) {
                if ($existing['status'] !== 'draft') {
                    foreach (self::LOCKED_AFTER_STOCK as $k) {
                        if (! array_key_exists($k, $row)) {
                            continue;
                        }
                        $a = (string) ($row[$k] ?? '');
                        $b = (string) ($existing[$k] ?? '');
                        if ($k === 'cost' && (float) $a === (float) $b) {
                            continue;
                        }
                        if ($k === 'purchase_date' && substr($a, 0, 10) === substr($b, 0, 10)) {
                            continue;
                        }
                        if ($a !== $b) {
                            unset($row[$k]);
                        }
                    }
                }
                $row['updated_by'] = $ctx['user']['id'];
                Db::update('products', $row, 'id=?', [$existing['id']]);
                $id = $existing['id'];
                $changes = [];
                foreach ($row as $k => $v) {
                    if ($k !== 'attrs' && (string) ($v ?? '') !== (string) ($existing[$k] ?? '')) {
                        $changes[$k] = [$existing[$k] ?? null, $v];
                    }
                }
                Core::audit($ctx, 'update', 'product', $id, ['code' => $code, 'changes' => $changes]);
            } else {
                $row['status'] = 'draft';
                $row['created_by'] = $ctx['user']['id'];
                $row['branch_id'] = $row['branch_id'] ?? $ctx['branchId'];
                if ($division === 'M') {
                    $row['origin'] = 'manufactured';
                }
                $id = Db::insert('products', $row);
                Core::audit($ctx, 'create', 'product', $id, ['code' => $code, 'division' => $division]);
            }

            return ['id' => $id, 'code' => $code];
        });
    }

    public static function remove(array $ctx, int $id): bool
    {
        Core::requirePerm($ctx, 'products.delete');
        $p = Db::one('SELECT * FROM products WHERE id=?', [$id]);
        Core::assert($p, 'Product not found');
        if ($p['status'] !== 'draft') {
            throw new AppError('Only draft codes (never stocked) can be deleted');
        }
        if (Db::one('SELECT 1 FROM voucher_lines WHERE product_id=? LIMIT 1', [$id])) {
            throw new AppError('Code is used on a document and cannot be deleted');
        }
        Db::exec('DELETE FROM product_attachments WHERE product_id=?', [$id]);
        Db::exec('DELETE FROM products WHERE id=?', [$id]);
        Core::audit($ctx, 'delete', 'product', $id, ['code' => $p['code']]);

        return true;
    }

    public static function addAttachment(array $ctx, int $productId, string $filePath, ?string $kind, ?string $title): int
    {
        Core::requirePerm($ctx, 'products.edit');
        Core::assert(is_file($filePath), 'File not found');
        $dest = $filePath;
        $dir = Core::setting('attachments_dir', '');
        if ($dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $dest = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$productId.'_'.time().'_'.basename($filePath);
            copy($filePath, $dest);
        }
        $id = Db::insert('product_attachments', ['product_id' => $productId, 'file_path' => $dest, 'kind' => $kind ?: (preg_match('/\.pdf$/i', $filePath) ? 'certificate' : 'image'),
            'title' => $title ?: preg_replace('/^[0-9a-f]{12}_/', '', basename($filePath)), 'created_by' => $ctx['user']['id']]);
        if ($kind === 'picture') {
            Db::update('products', ['picture_path' => $dest], 'id=?', [$productId]);
        }
        Core::audit($ctx, 'attach', 'product', $productId, ['file' => $dest]);

        return $id;
    }

    public static function removeAttachment(array $ctx, int $id): bool
    {
        Core::requirePerm($ctx, 'products.edit');
        Db::exec('DELETE FROM product_attachments WHERE id=?', [$id]);

        return true;
    }

    /** Code status enquiry: full life cycle with running balance */
    public static function enquiry(array $ctx, $code): array
    {
        Core::requirePerm($ctx, 'products.view');
        $p = self::findByCode($ctx, $code);
        if (! $p) {
            throw new AppError("Code $code not found");
        }
        $rows = Db::query('SELECT sm.*, v.voucher_date, v.party_name, v.net_total, vt.name type_name, b.code branch_code, l.taxable line_amount, l.rate line_rate,
            jc.job_no, COALESCE(v.party_name, pa.name) party
            FROM stock_movements sm LEFT JOIN vouchers v ON v.id=sm.voucher_id LEFT JOIN voucher_types vt ON vt.code=sm.voucher_type LEFT JOIN branches b ON b.id=sm.branch_id
            LEFT JOIN voucher_lines l ON l.id=sm.line_id LEFT JOIN job_cards jc ON jc.id=sm.job_card_id LEFT JOIN parties pa ON pa.id=sm.party_id
            WHERE sm.product_id=? ORDER BY sm.move_date, sm.id', [$p['id']]);
        $pcs = 0;
        $carat = 0;
        $cost = 0;
        $seeCost = Core::hasPerm($ctx, 'cost.view');
        foreach ($rows as &$r) {
            if (! $r['reversed']) {
                $pcs += $r['direction'] * $r['pcs'];
                $carat += $r['direction'] * $r['carat'];
                $cost += $r['direction'] * $r['cost'];
            }
            $r['bal_pcs'] = Core::r3($pcs);
            $r['bal_carat'] = Core::r3($carat);
            $r['bal_cost'] = $seeCost ? Core::r2($cost) : null;
            if (! $seeCost) {
                $r['cost'] = null;
            }
        }
        unset($r);
        $docs = Db::query('SELECT v.id, v.voucher_type, v.voucher_no, v.voucher_date, v.status, v.party_name, l.pcs, l.carat, l.gross_wt, l.taxable amount, vt.name type_name
            FROM voucher_lines l JOIN vouchers v ON v.id=l.voucher_id JOIN voucher_types vt ON vt.code=v.voucher_type WHERE l.product_id=? ORDER BY v.voucher_date, v.id', [$p['id']]);
        $jobs = Db::query("SELECT jc.job_no, jc.job_date, jc.status, jc.product_code, 'component' role FROM job_card_items i JOIN job_cards jc ON jc.id=i.job_card_id WHERE i.product_id=?
            UNION ALL SELECT job_no, job_date, status, product_code, 'finished' FROM job_cards WHERE product_id=?", [$p['id'], $p['id']]);
        $dism = Db::query('SELECT doc_no, doc_date, original_cost, loss_value FROM dismantles WHERE product_id=?', [$p['id']]);
        if (! $seeCost) {
            $dism = array_map(fn ($d) => ['original_cost' => null, 'loss_value' => null] + $d, $dism);
        }
        $supplier = $p['supplier_id'] ? Db::one('SELECT code, name FROM parties WHERE id=?', [$p['supplier_id']]) : null;

        return ['product' => $p, 'supplier' => $supplier, 'movements' => $rows, 'documents' => $docs, 'jobs' => $jobs, 'dismantles' => $dism,
            'closing' => ['pcs' => Core::r3($pcs), 'carat' => Core::r3($carat), 'cost' => $seeCost ? Core::r2($cost) : null, 'status' => $p['status']]];
    }

    public static function openingStock(array $ctx, array $ids, ?string $date, $branchId): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        Core::assert($ids, 'Select draft codes to add to opening stock');
        $prods = Db::query('SELECT * FROM products WHERE id IN ('.Db::in($ids).") AND status='draft'", $ids);
        Core::assert($prods, 'Select draft codes to add to opening stock');

        return Vouchers::save($ctx, ['voucher_type' => 'OPS', 'voucher_date' => $date ?: Core::today(), 'branch_id' => $branchId ?: $ctx['branchId'], 'narration' => 'Opening stock of product codes', 'post' => true,
            'lines' => array_map(fn ($p) => ['line_kind' => 'product', 'product_id' => $p['id'], 'description' => $p['description'], 'pcs' => $p['pcs'], 'carat' => $p['carat_wt'], 'gross_wt' => $p['gross_wt'], 'amount' => $p['cost'], 'rate_basis' => 'lump'], $prods)]);
    }
}
