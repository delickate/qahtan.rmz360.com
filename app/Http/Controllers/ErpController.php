<?php

namespace App\Http\Controllers;

use App\Erp\AppError;
use App\Erp\Approval;
use App\Erp\Core;
use App\Erp\Db;
use App\Erp\Services\Admin;
use App\Erp\Services\Auth;
use App\Erp\Services\Manufacturing;
use App\Erp\Services\Masters;
use App\Erp\Services\Output;
use App\Erp\Services\Products;
use App\Erp\Services\Reports;
use App\Erp\Services\Vouchers;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Web front controller. The browser UI calls POST /rpc {method, args} with the same method names
 * as the desktop application's IPC API, so both share one UI and one set of business rules.
 */
class ErpController extends Controller
{
    private const PUBLIC = ['app.status', 'db.getConfig', 'db.test', 'db.saveConfig', 'auth.login', 'auth.recoveryQuestion', 'auth.recoverPassword', 'auth.branches', 'auth.financialYears'];

    public function index()
    {
        try {
            $installed = (bool) Db::one("SHOW TABLES LIKE 'companies'");
        } catch (\Throwable $e) {
            $installed = false;
            $err = $e->getMessage();
        }
        if (! $installed) {
            return response()->view('erp-install', ['error' => $err ?? null], 503);
        }

        return view('erp');
    }

    private function ctx(): array
    {
        $c = Auth::current();
        if (! $c) {
            throw new AppError('Your session has ended. Please log in again.', 'AUTH');
        }

        return $c;
    }

    public function rpc(Request $request)
    {
        $method = (string) $request->input('method');
        $args = $request->input('args', []);
        if (! is_array($args)) {
            $args = [];
        }
        $a = fn ($i, $d = null) => $args[$i] ?? $d;
        try {
            $ctx = in_array($method, self::PUBLIC, true) ? null : $this->ctx();
            Approval::reset();
            foreach ($args as $arg) {
                if ($ctx && is_array($arg) && is_array($arg['authorizer'] ?? null) && ! empty($arg['authorizer']['username'])) {
                    Approval::authenticate($arg['authorizer']);
                }
            }
            $result = match ($method) {
                'app.status' => ['dbReady' => true, 'dbError' => null, 'web' => true, 'session' => Auth::publicSession()],
                'db.getConfig' => ['host' => config('database.connections.mysql.host'), 'port' => config('database.connections.mysql.port'), 'user' => config('database.connections.mysql.username'), 'password' => '', 'database' => config('database.connections.mysql.database')],
                'db.test', 'db.saveConfig' => throw new AppError('On the website the database connection is configured in the .env file on the server.'),
                'auth.branches' => Db::query('SELECT id, code, name FROM branches WHERE is_active=1 ORDER BY id'),
                'auth.financialYears' => Db::query('SELECT id, name, start_date, end_date, (CURDATE() BETWEEN start_date AND end_date) AS is_current FROM financial_years ORDER BY start_date DESC'),
                'auth.login' => Auth::login($a(0, [])),
                'auth.logout' => Auth::logout(),
                'auth.session' => Auth::publicSession($ctx),
                'auth.switchBranch' => Auth::switchBranch($a(0)),
                'auth.changePassword' => Auth::changePassword($ctx, $a(0, [])),
                'auth.recoveryQuestion' => Auth::recoveryQuestion($a(0)),
                'auth.recoverPassword' => Auth::recoverPassword($a(0, [])),

                'crud.meta' => Masters::meta($ctx, $a(0)),
                'crud.list' => Masters::list($ctx, $a(0), $a(1, []) ?: []),
                'crud.get' => Masters::get($ctx, $a(0), $a(1)),
                'crud.save' => Masters::save($ctx, $a(0), $a(1, [])),
                'crud.delete' => Masters::remove($ctx, $a(0), $a(1)),
                'ref.options' => Masters::options($ctx, $a(0)),
                'roles.permissions' => Masters::rolePermissions($ctx, $a(0)),
                'roles.savePermissions' => Masters::saveRolePermissions($ctx, $a(0), $a(1, [])),
                'parties.approveBank' => Masters::approveBankChange($ctx, (int) $a(0)),
                'parties.rejectBank' => Masters::rejectBankChange($ctx, (int) $a(0), $a(1)),

                'products.meta' => Products::meta($ctx, $a(0)),
                'products.list' => Products::list($ctx, $a(0, []) ?: []),
                'products.get' => Products::get($ctx, (int) $a(0)),
                'products.find' => Products::findByCode($ctx, $a(0)),
                'products.save' => Products::save($ctx, $a(0, [])),
                'products.delete' => Products::remove($ctx, (int) $a(0)),
                'products.enquiry' => Products::enquiry($ctx, $a(0)),
                'products.openingStock' => Products::openingStock($ctx, $a(0, []), $a(1), $a(2)),
                'products.addAttachment' => Products::addAttachment($ctx, (int) $a(0), $this->allowedFile($a(1)), $a(2), $a(3)),
                'products.removeAttachment' => Products::removeAttachment($ctx, (int) $a(0)),

                'vouchers.list' => Vouchers::list($ctx, $a(0, []) ?: []),
                'vouchers.get' => Vouchers::get($ctx, (int) $a(0)),
                'vouchers.save' => Vouchers::save($ctx, $a(0, [])),
                'vouchers.post' => Vouchers::post($ctx, (int) $a(0), $a(1, []) ?: []),
                'vouchers.approve' => Vouchers::approve($ctx, (int) $a(0), $a(1, []) ?: []),
                'vouchers.reject' => Vouchers::reject($ctx, (int) $a(0), $a(1)),
                'vouchers.cancel' => Vouchers::cancel($ctx, (int) $a(0), $a(1)),
                'vouchers.receiveTransfer' => Vouchers::receiveTransfer($ctx, (int) $a(0)),
                'vouchers.convertProforma' => Vouchers::convertProforma($ctx, (int) $a(0), $a(1)),
                'vouchers.returnable' => Vouchers::returnable($ctx, (int) $a(0)),
                'vouchers.openInvoices' => Vouchers::openInvoices($ctx, (int) $a(0)),
                'vouchers.partyBalance' => Vouchers::partyBalance($ctx, (int) $a(0)),
                'vouchers.clone' => Vouchers::clone($ctx, (int) $a(0)),
                'vouchers.types' => Vouchers::types(),
                'tax.data' => ['categories' => Db::query('SELECT * FROM tax_categories'), 'rules' => Db::query('SELECT * FROM tax_rules WHERE is_active=1')],

                'mfg.list' => Manufacturing::list($ctx, $a(0, []) ?: []),
                'mfg.get' => Manufacturing::get($ctx, (int) $a(0)),
                'mfg.save' => Manufacturing::save($ctx, $a(0, [])),
                'mfg.issue' => Manufacturing::issue($ctx, (int) $a(0), $a(1, []) ?: []),
                'mfg.complete' => Manufacturing::complete($ctx, (int) $a(0), $a(1, []) ?: []),
                'mfg.cancel' => Manufacturing::cancel($ctx, (int) $a(0), $a(1)),
                'mfg.dismantlePreview' => Manufacturing::dismantlePreview($ctx, (int) $a(0)),
                'mfg.dismantle' => Manufacturing::dismantle($ctx, $a(0, [])),
                'mfg.dismantleList' => Manufacturing::dismantleList($ctx),

                'pdc.list' => Admin::pdcList($ctx, $a(0, []) ?: []),
                'pdc.action' => Admin::pdcAction($ctx, (int) $a(0), $a(1, []) ?: []),
                'fy.close' => Admin::fyClose($ctx, (int) $a(0)),
                'fy.reopen' => Admin::fyReopen($ctx, (int) $a(0), $a(1)),
                'settings.get' => Admin::getSettings($ctx),
                'settings.save' => Admin::saveSettings($ctx, $a(0, [])),
                'metal.setRate' => Admin::setMetalRate($ctx, (int) $a(0), $a(1)),
                'audit.list' => Admin::auditList($ctx, $a(0, []) ?: []),
                'dashboard.get' => Admin::dashboard($ctx),
                'backup.restoreFile' => Admin::restoreFromFile($ctx, $this->allowedFile($a(0), true)),
                'import.run' => Admin::importData($ctx, $a(0), $this->allowedFile($a(1), true), $a(2, []) ?: []),

                'reports.catalogue' => Reports::catalogue($ctx),
                'reports.run' => Reports::run($ctx, $a(0), $a(1, []) ?: []),
                'output.qr' => Output::qr((string) $a(0)),
                default => throw new AppError('Unknown API method: '.$method),
            };

            return response()->json(['ok' => true, 'result' => $result]);
        } catch (AppError $e) {
            return response()->json(['ok' => false, 'error' => ['message' => $e->getMessage(), 'code' => $e->errCode, 'data' => $e->data]]);
        } catch (\PDOException $e) {
            report($e);
            $msg = ($e->errorInfo[1] ?? 0) == 1062 ? 'Duplicate entry - the code / number already exists' : 'Database error: '.$e->getMessage();

            return response()->json(['ok' => false, 'error' => ['message' => $msg, 'code' => 'DB', 'data' => null]]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'error' => ['message' => $e->getMessage(), 'code' => 'ERROR', 'data' => null]]);
        }
    }

    /** Uploaded files live in storage/app/private/uploads; only those (or registered pictures) may be referenced. */
    private function uploadDir(): string
    {
        $d = storage_path('app/private/uploads');
        if (! is_dir($d)) {
            mkdir($d, 0775, true);
        }

        return $d;
    }

    private function allowedFile($path, bool $uploadsOnly = false): string
    {
        $real = $path ? realpath((string) $path) : false;
        if (! $real || ! is_file($real)) {
            throw new AppError('File not found');
        }
        if (str_starts_with(strtolower($real), strtolower(realpath($this->uploadDir())))) {
            return $real;
        }
        if (! $uploadsOnly && $this->isRegisteredPicture($real)) {
            return $real;
        }
        throw new AppError('File is not accessible');
    }

    private function isRegisteredPicture(string $real): bool
    {
        $roots = array_filter([Core::setting('picture_drive', ''), Core::setting('attachments_dir', ''), $this->uploadDir()]);
        foreach ($roots as $r) {
            $rr = realpath($r);
            if ($rr && str_starts_with(strtolower($real), strtolower($rr).DIRECTORY_SEPARATOR)) {
                return true;
            }
        }
        $norm = str_replace('/', '\\', $real);

        return (bool) Db::one('SELECT 1 FROM products WHERE picture_path IN (?,?) UNION SELECT 1 FROM product_attachments WHERE file_path IN (?,?) UNION SELECT 1 FROM job_cards WHERE picture_path IN (?,?) UNION SELECT 1 FROM parties WHERE id_copy_path IN (?,?) LIMIT 1',
            [$real, $norm, $real, $norm, $real, $norm, $real, $norm]);
    }

    public function picture(Request $request)
    {
        $this->ctx();
        $real = realpath((string) $request->query('path'));
        if (! $real || ! is_file($real) || ! preg_match('/\.(jpe?g|png|bmp|gif|webp|pdf)$/i', $real) || ! $this->isRegisteredPicture($real)) {
            abort(404);
        }

        return response()->file($real, ['Cache-Control' => 'private, max-age=600']);
    }

    public function upload(Request $request)
    {
        try {
            $this->ctx();
            $request->validate(['file' => 'required|file|max:65536']);
            $f = $request->file('file');
            $ext = strtolower($f->getClientOriginalExtension());
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'bmp', 'webp', 'gif', 'pdf', 'xlsx', 'xls', 'csv', 'sql'], true)) {
                throw new AppError('File type not allowed');
            }
            $name = Str::random(12).'_'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $f->getClientOriginalName());
            $f->move($this->uploadDir(), $name);

            return response()->json(['ok' => true, 'result' => $this->uploadDir().DIRECTORY_SEPARATOR.$name]);
        } catch (AppError $e) {
            return response()->json(['ok' => false, 'error' => ['message' => $e->getMessage(), 'code' => $e->errCode]]);
        }
    }

    public function export(Request $request)
    {
        $this->ctx();
        $kind = $request->input('kind');
        $report = json_decode((string) $request->input('report'), true) ?: [];
        $name = preg_replace('/[^\w\- ]+/', '_', $report['title'] ?? 'report') ?: 'report';
        $tmp = tempnam(sys_get_temp_dir(), 'qj');
        if ($kind === 'csv') {
            Output::csv($report, $tmp);

            return response()->download($tmp, "$name.csv", ['Content-Type' => 'text/csv'])->deleteFileAfterSend();
        }
        Output::xlsx($report, $tmp);

        return response()->download($tmp, "$name.xlsx")->deleteFileAfterSend();
    }

    public function backup()
    {
        $file = Admin::backupToFile($this->ctx());

        return response()->download($file, basename($file))->deleteFileAfterSend();
    }

    public function importTemplate(string $kind)
    {
        $ctx = $this->ctx();
        Core::requirePerm($ctx, 'import.data');

        return response()->download(Admin::templateFile($kind), "import-$kind.xlsx")->deleteFileAfterSend();
    }
}
