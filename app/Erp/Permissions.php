<?php

namespace App\Erp;

/** Permission catalogue - identical keys to the desktop application (shared role_permissions table). */
class Permissions
{
    public const LIST = [
        ['dashboard.view', 'Dashboard', 'View dashboard'], ['master.view', 'Masters', 'View master data'], ['master.edit', 'Masters', 'Create / edit master data'],
        ['accounts.edit', 'Masters', 'Edit chart of accounts'], ['parties.edit', 'Masters', 'Create / edit customers & suppliers'], ['tax.manage', 'Administration', 'Configure VAT categories & rules'],
        ['users.manage', 'Administration', 'Manage users'], ['roles.manage', 'Administration', 'Manage roles & permissions'], ['settings.manage', 'Administration', 'System settings & voucher numbering'],
        ['fy.manage', 'Administration', 'Financial year opening / closing'], ['backup.manage', 'Administration', 'Backup & restore'], ['import.data', 'Administration', 'Import data (Excel / CSV)'],
        ['audit.view', 'Administration', 'View audit trail'], ['products.view', 'Catalogue', 'View products'], ['products.edit', 'Catalogue', 'Create / edit product codes'],
        ['products.delete', 'Catalogue', 'Delete draft product codes'], ['sales.view', 'Sales', 'View sales documents'], ['sales.create', 'Sales', 'Create sales documents'],
        ['sales.post', 'Sales', 'Post sales documents'], ['sales.cancel', 'Sales', 'Cancel posted sales'], ['sales.return_excess', 'Sales', 'Authorize returns exceeding original sale'],
        ['pos.use', 'Sales', 'Use Point of Sale'], ['purchases.view', 'Purchases', 'View purchases'], ['purchases.create', 'Purchases', 'Create purchases'],
        ['purchases.post', 'Purchases', 'Post purchases'], ['purchases.cancel', 'Purchases', 'Cancel posted purchases'], ['transfers.view', 'Branch Transfers', 'View transfers'],
        ['transfers.create', 'Branch Transfers', 'Create transfers'], ['transfers.post', 'Branch Transfers', 'Post transfers'], ['transfers.receive', 'Branch Transfers', 'Approve / receive transfers'],
        ['transfers.cancel', 'Branch Transfers', 'Cancel transfers'], ['accounting.view', 'Accounting', 'View vouchers'], ['accounting.create', 'Accounting', 'Create receipts, payments, JV, notes'],
        ['accounting.post', 'Accounting', 'Post accounting vouchers'], ['accounting.cancel', 'Accounting', 'Cancel / reverse accounting vouchers'], ['accounting.pdc', 'Accounting', 'Manage PDC status (clear / bounce)'],
        ['metal.view', 'Metal', 'View metal transactions'], ['metal.create', 'Metal', 'Create metal receipts / payments / fixing'], ['metal.post', 'Metal', 'Post metal transactions'],
        ['metal.cancel', 'Metal', 'Cancel metal transactions / fixing'], ['inventory.view', 'Inventory', 'View inventory'], ['inventory.create', 'Inventory', 'Stock adjustments & verification'],
        ['inventory.post', 'Inventory', 'Post stock adjustments'], ['inventory.cancel', 'Inventory', 'Cancel stock adjustments'], ['inventory.negative', 'Inventory', 'Authorize negative stock'],
        ['manufacturing.view', 'Manufacturing', 'View job cards'], ['manufacturing.create', 'Manufacturing', 'Create job cards'], ['manufacturing.post', 'Manufacturing', 'Issue / complete job cards'],
        ['manufacturing.dismantle', 'Manufacturing', 'Dismantle products'], ['tax.override', 'VAT', 'Override VAT treatment on documents'],
        ['approve.vouchers', 'Approvals', 'Approve vouchers (above limit / approval required)'], ['reports.sales', 'Reports', 'Sales reports'], ['reports.purchase', 'Reports', 'Purchase reports'],
        ['reports.inventory', 'Reports', 'Inventory reports'], ['reports.financial', 'Reports', 'Financial reports'], ['reports.vat', 'Reports', 'VAT reports'],
        ['reports.manufacturing', 'Reports', 'Manufacturing reports'], ['hr.view', 'HR', 'View employees'], ['hr.edit', 'HR', 'Edit employees'],
        ['cost.view', 'Catalogue', 'See cost prices of products'], ['reports.profit', 'Reports', 'See cost and profit figures in reports'],
        ['vouchers.backdate', 'Approvals', 'Post backdated entries'], ['parties.approve_bank', 'Approvals', 'Approve changes to supplier bank details'],
        ['kyc.override', 'Approvals', 'Allow sales when customer identity checks (KYC) are incomplete'], ['sales.below_cost', 'Approvals', 'Allow selling below cost'],
    ];

    public const CATEGORY_PERM = [
        'sales' => 'sales', 'sales_return' => 'sales', 'proforma' => 'sales', 'consignment_out' => 'sales', 'consignment_return' => 'sales',
        'purchase' => 'purchases', 'purchase_return' => 'purchases', 'consignment_in' => 'purchases', 'consignment_in_return' => 'purchases',
        'transfer_out' => 'transfers', 'transfer_in' => 'transfers', 'transfer_return' => 'transfers',
        'receipt' => 'accounting', 'payment' => 'accounting', 'journal' => 'accounting', 'opening' => 'accounting', 'credit_note' => 'accounting', 'debit_note' => 'accounting', 'pdc' => 'accounting', 'closing' => 'accounting',
        'metal_receipt' => 'metal', 'metal_payment' => 'metal', 'fixing_purchase' => 'metal', 'fixing_sale' => 'metal', 'opening_metal' => 'metal',
        'adjustment' => 'inventory', 'opening_stock' => 'inventory', 'manufacturing' => 'manufacturing', 'dismantle' => 'manufacturing',
    ];
}
