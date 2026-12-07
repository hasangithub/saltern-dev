<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\JournalDetail;
use App\Models\JournalEntry;
use App\Models\Ledger;
use App\Models\OwnerLoan;
use App\Models\PaymentMethod;
use App\Models\StaffLoan;
use App\Models\SubAccountGroup;
use App\Models\SubLedger;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\Rule;
use App\Models\ServiceChargeRefund;
use App\Models\WeighbridgeEntry;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\DB;

class VoucherController extends Controller
{
    public function index(Request $request)
    {
        return view('vouchers.index');
    }

    public function data()
    {
        $entries = Voucher::with([
            'paymentMethod',
            'bank'
        ])
            ->orderBy('id', 'desc');


        return DataTables::of($entries)

            ->editColumn('created_at', function ($row) {
                return $row->created_at->format('Y-m-d');
            })

            ->editColumn('name', function ($row) {
                return '<span class="d-inline-block text-truncate" style="max-width:150px;" title="' . $row->name . '">'
                    . e($row->name) .
                    '</span>';
            })

            ->editColumn('description', function ($row) {
                return '<div style="max-width:200px; line-height:1.2em; max-height:2.4em; overflow:hidden; white-space:normal; cursor:pointer;"
                    title="' . e($row->description) . '"
                    ondblclick="navigator.clipboard.writeText(this.innerText).then(() => alert(\'Copied!\'+this.innerText))">'
                    . e($row->description) .
                    '</div>';
            })

            ->addColumn('bank', function ($row) {
                if ($row->bank_sub_ledger_id && $row->bank) {
                    return $row->bank->name . ' / ' . $row->cheque_no . ' / ' . $row->cheque_date;
                }
                return '-';
            })

            ->filterColumn('bank', function ($query, $keyword) {
                $query->whereHas('bank', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%");
                });
            })

            ->addColumn('ledger', function ($row) {
                $ledger = optional($row->ledger)->name ?? '-';
                $sub = optional(optional($row->ledger)->subLedgers)->name ?? '-';
                return $ledger . ' - ' . $sub;
            })

            ->filterColumn('ledger', function ($query, $keyword) {
                $query->whereHas('ledger', function ($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%")
                        ->orWhereHas('subLedgers', function ($q2) use ($keyword) {
                            $q2->where('name', 'like', "%{$keyword}%");
                        });
                });
            })

            ->addColumn('action', function ($row) {
                return '
            <a href="' . route('vouchers.print', $row->id) . '" class="btn btn-sm btn-primary" target="_blank">
                <i class="fa fa-print"></i> Print
            </a>
            <a href="' . route('vouchers.show', $row->id) . '" class="btn btn-default btn-xs">
                <i class="fas fa-eye"></i> View
            </a>
            <form action="' . route('vouchers.destroy', $row->id) . '"
              method="POST"
              style="display:inline-block;"
              onsubmit="return confirm(\'Are you sure you want to delete this voucher?\');">

            ' . csrf_field() . '
            ' . method_field('DELETE') . '

            <button type="submit"
                    class="btn btn-danger btn-xs">
                <i class="fas fa-trash"></i> Delete
            </button>

        </form>
            ';
            })

            ->rawColumns(['name', 'description', 'bank', 'ledger', 'action'])
            ->make(true);
    }


    public function create()
    {
        $paymentMethods = PaymentMethod::all();
        $banks = SubLedger::where('ledger_id', 11)->get();
        $ledgers = Ledger::all();
        $subAccounts = SubAccountGroup::all();
        $ownerLoans = OwnerLoan::with('membership')->where('status', 'approved')->whereNull('voucher_id')->where('is_migrated', false)->get();
        $staffLoans = StaffLoan::with('user')->where('status', 'approved')->whereNull('voucher_id')->where('is_migrated', false)->get();

        return view('vouchers.create', compact('paymentMethods', 'banks', 'ledgers', 'ownerLoans', 'subAccounts', 'staffLoans'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'description' => 'required|string',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'bank_sub_ledger_id' => 'required_if:payment_method_id,1|nullable|exists:sub_ledgers,id',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_date' => 'nullable|date',
            'amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'status' => 'nullable',
            'owner_loan_id' => [
                'nullable',
                'exists:owner_loans,id',
                Rule::prohibitedIf(fn() => $request->staff_loan_id !== null),
            ],
            'staff_loan_id' => [
                'nullable',
                'exists:staff_loans,id',
                Rule::prohibitedIf(fn() => $request->owner_loan_id !== null),
            ],
            'ledger_id' => 'required_without_all:owner_loan_id,staff_loan_id',
            'sub_ledger_id' => 'nullable|exists:sub_ledgers,id',
        ]);

        $voucher = Voucher::create($validated);

        if ($request->filled('owner_loan_id')) {
            $ownerLoan = OwnerLoan::findOrFail($request->owner_loan_id);

            $ownerLoan->update([
                'voucher_id' => $voucher->id,
            ]);
        }

        if ($request->filled('staff_loan_id')) {
            $staffLoan = StaffLoan::findOrFail($request->staff_loan_id);

            $staffLoan->update([
                'voucher_id' => $voucher->id,
            ]);
        }

        $description = "Voucher#" . $voucher->id . " " . $validated['description'];

        if ($validated['payment_method_id'] == 1 && !empty($validated['cheque_no'])) {
            $description .= " (Cheque No: " . $validated['cheque_no'] . ")";
        }


        $journal = JournalEntry::create([
            'journal_date' => Carbon::now()->toDateString(), // YYYY-MM-DD
            'description' => $description,
        ]);

        if ($request->filled('owner_loan_id')) {

            $details = [
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 12,
                    'sub_ledger_id' => 115,
                    'debit_amount' => $validated['amount'],
                    'credit_amount' => null,
                    'description' => "Voucher#" . $voucher->id . " Loan Disbursed to Owner#" . $ownerLoan->membership->owner_id,
                ],
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 11,
                    'sub_ledger_id' => $validated['payment_method_id'] == 1 ? $validated['bank_sub_ledger_id'] : 103,
                    'debit_amount' => null,
                    'credit_amount' => $validated['amount'],
                    'description' => "Voucher#" . $voucher->id,
                ],
            ];
        } elseif ($request->filled('staff_loan_id')) {
            $details = [
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 12,
                    'sub_ledger_id' => 116,
                    'debit_amount' => $validated['amount'],
                    'credit_amount' => null,
                    'description' => "Voucher#" . $voucher->id . " Loan Disbursed to Staff#" . $staffLoan->user_id,
                ],
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 11,
                    'sub_ledger_id' => $validated['payment_method_id'] == 1 ? $validated['bank_sub_ledger_id'] : 103,
                    'debit_amount' => null,
                    'credit_amount' => $validated['amount'],
                    'description' => "Voucher#" . $voucher->id,
                ],
            ];
        } else {
            $details = [
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => $request->input('ledger_id'),
                    'sub_ledger_id' => $request->input('sub_ledger_id'),
                    'debit_amount' => $validated['amount'],
                    'credit_amount' => null,
                    'description' => "Voucher#" . $voucher->id . " " . $validated['description'],
                ],
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 11,
                    'sub_ledger_id' => $validated['payment_method_id'] == 1 ? $validated['bank_sub_ledger_id'] : 103,
                    'debit_amount' => null,
                    'credit_amount' => $validated['amount'],
                    'description' => "Voucher#" . $voucher->id . " " . $validated['description'],
                ],
            ];
        }

        JournalDetail::insert($details);

        return redirect()->route('vouchers.create')->with('success', 'Voucher request submitted successfully.');
    }

    public function show($id)
    {
        $voucher = Voucher::findOrFail($id);

        return view('vouchers.show', compact('voucher'));
    }

    public function approve(Request $request, $id)
    {
        $voucher = Voucher::findOrFail($id);

        // Validate and save the approved amount
        $request->validate([
            'note' => 'nullable|string|min:1',
        ]);

        $voucher->note   = $request->note;
        $voucher->status = 'approved'; // Update status to approved
        $voucher->save();

        return redirect()->route('vouchers.show', $voucher->id)
            ->with('success', 'Voucher approved successfully.');
    }

    public function printVoucherReport(Request $request)
    {
        $request->validate([
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
        ]);

        $fromDate = Carbon::parse($request->from_date)->startOfDay();
        $toDate = Carbon::parse($request->to_date)->endOfDay();

        $query = Voucher::with(['paymentMethod', 'bank']);

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $query->whereBetween('created_at', [
                $fromDate,
                $toDate
            ]);
        }

        $vouchers = $query->orderBy('created_at', 'desc')->get();

        $totalAmount = $vouchers->sum('amount');

        $pdf = Pdf::loadView('reports.voucher.report', [
            'vouchers' => $vouchers,
            'totalAmount' => $totalAmount,
            'fromDate' => $request->from_date,
            'toDate' => $request->to_date,
        ])
            ->setPaper('A4', 'portrait')
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
            ]);

        return $pdf->stream('voucher-report.pdf');
    }

    public function printVoucher($id)
    {
        $voucher = Voucher::findOrFail($id);

        $pdf = Pdf::loadView('vouchers.print', compact('voucher'))->setPaper('a4', 'portrait');

        return $pdf->stream("voucher_{$voucher->id}.pdf");
    }

    public function getSubledgerBalance($id)
    {
        $balance = JournalDetail::where('sub_ledger_id', $id)
            ->selectRaw('SUM(debit_amount) - SUM(credit_amount) as balance')
            ->value('balance');

        return response()->json(['balance' => $balance ?? 0]);
    }

    // Show form to create a refund voucher
    public function createRefundVoucher()
    {
        $paymentMethods = PaymentMethod::all();
        $banks = SubLedger::where('ledger_id', 11)->get();
        $ledgers = Ledger::all();
        $subAccounts = SubAccountGroup::all();

        // Load only refunds not yet vouchered
        $refunds = ServiceChargeRefund::with(['memberships.saltern.yahai', 'memberships.owner'])
            ->whereNull('voucher_id')
            ->get()
            ->sortBy(function ($refund) {
                return $refund->memberships->saltern->yahai->name ?? '';
            });

        return view('vouchers.refund_create', compact('paymentMethods', 'banks', 'ledgers', 'subAccounts', 'refunds'));
    }

    // Store refund voucher
    public function storeRefundVoucherOld(Request $request)
    {

        $validated = $request->validate([
            'refund_id' => 'required|exists:service_charge_refunds,id',
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'description' => 'required|string',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'bank_sub_ledger_id' => 'nullable|exists:sub_ledgers,id',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_date' => 'nullable|date',
            'amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'ledger_id' => 'required',
            'sub_ledger_id' => 'nullable|exists:sub_ledgers,id',
        ]);

        // Create voucher
        $voucher = Voucher::create($validated);

        // Update refund record with voucher_id
        $refund = ServiceChargeRefund::findOrFail($validated['refund_id']);
        $refund->update(['voucher_id' => $voucher->id]);

        // Journal entry
        $description = "Refund Voucher#" . $voucher->id . " " . $validated['description'];
        if ($validated['payment_method_id'] == 1 && !empty($validated['cheque_no'])) {
            $description .= " (Cheque No: " . $validated['cheque_no'] . ")";
        }

        $journal = JournalEntry::create([
            'journal_date' => now()->toDateString(),
            'description' => $description,
        ]);

        $membership = $refund->memberships;
        $salternName = $membership->saltern->name ?? '-';
        $yahaiName = $membership->saltern->yahai->name ?? '-';
        $ownerName = $membership->owner->name_with_initial ?? '-';

        $descriptionText = "Refund Voucher#{$voucher->id} | Membership#{$membership->id} | {$yahaiName} {$salternName} | {$ownerName}";


        $details = [
            [
                'journal_id' => $journal->id,
                'ledger_id' => $request->input('ledger_id'),
                'sub_ledger_id' => $request->input('sub_ledger_id'),
                'debit_amount' => $validated['amount'],
                'credit_amount' => null,
                'description' => $descriptionText,
            ],
            [
                'journal_id' => $journal->id,
                'ledger_id' => 11,
                'sub_ledger_id' => $validated['payment_method_id'] == 1 ? $validated['bank_sub_ledger_id'] : 103,
                'debit_amount' => null,
                'credit_amount' => $validated['amount'],
                'description' => $descriptionText,
            ],
        ];

        JournalDetail::insert($details);

        return redirect()->route('vouchers.refund.create')->with('success', 'Refund Voucher created successfully.');
    }


    public function storeRefundVoucher(Request $request)
    {
        $validated = $request->validate([
            'refund_id' => 'required|exists:service_charge_refunds,id',
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'description' => 'required|string',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'bank_sub_ledger_id' => 'nullable|exists:sub_ledgers,id',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_date' => 'nullable|date',
            'amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'ledger_id' => 'required',
            'sub_ledger_id' => 'nullable|exists:sub_ledgers,id',
            'action' => 'nullable|in:save,print',
        ]);

        $action = $validated['action'] ?? 'save';

        // Validate cheque details when printing
        if ($action === 'print') {
            $request->validate([
                'payment_method_id' => 'required|in:1',
                'cheque_date' => 'required|date',
                'amount' => 'required|numeric|gt:0',
            ]);
        }

        // Remove action before inserting voucher
        unset($validated['action']);

        // Database transaction
        $voucher = DB::transaction(function () use ($validated) {

            // Lock refund record to prevent duplicate voucher creation
            $refund = ServiceChargeRefund::where('id', $validated['refund_id'])
                ->lockForUpdate()
                ->firstOrFail();

            // Prevent creating another voucher for the same refund
            if ($refund->voucher_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'refund_id' => 'A voucher has already been created for this refund.',
                ]);
            }

            // Create voucher
            $voucher = Voucher::create($validated);

            // Update refund record
            $refund->update([
                'voucher_id' => $voucher->id
            ]);

            // Journal entry
            $description = "Refund Voucher#" . $voucher->id . " " . $validated['description'];

            if ($validated['payment_method_id'] == 1 && !empty($validated['cheque_no'])) {
                $description .= " (Cheque No: " . $validated['cheque_no'] . ")";
            }

            $journal = JournalEntry::create([
                'journal_date' => now()->toDateString(),
                'description' => $description,
            ]);

            $membership = $refund->memberships;

            $salternName = $membership->saltern->name ?? '-';
            $yahaiName = $membership->saltern->yahai->name ?? '-';
            $ownerName = $membership->owner->name_with_initial ?? '-';

            $descriptionText = "Refund Voucher#{$voucher->id} | Membership#{$membership->id} | {$yahaiName} {$salternName} | {$ownerName}";

            $details = [
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => $validated['ledger_id'],
                    'sub_ledger_id' => $validated['sub_ledger_id'],
                    'debit_amount' => $validated['amount'],
                    'credit_amount' => null,
                    'description' => $descriptionText,
                ],
                [
                    'journal_id' => $journal->id,
                    'ledger_id' => 11,
                    'sub_ledger_id' => $validated['payment_method_id'] == 1
                        ? $validated['bank_sub_ledger_id']
                        : 103,
                    'debit_amount' => null,
                    'credit_amount' => $validated['amount'],
                    'description' => $descriptionText,
                ],
            ];

            JournalDetail::insert($details);

            return $voucher;
        });

        // Transaction successfully committed

        // Save & Print


        if ($action === 'print') {

            return response()->json([
                'success' => true,
                'message' => 'Refund Voucher created successfully.',
                'print_url' => route('vouchers.refund.print-cheque', $voucher->id),
            ]);
        }

        // Normal Save
        return redirect()
            ->route('vouchers.refund.create')
            ->with('success', 'Refund Voucher created successfully.');
    }



    public function destroy(int $id)
    {
        abort_unless(auth()->user()->can('vouchers.delete'), 403);
        $voucher = Voucher::findOrFail($id);

        if ($voucher->status !== 'pending') {
            return redirect()
                ->back()
                ->with('error', 'Only pending vouchers can be deleted.');
        }

        $voucher->deleted_by = auth('web')->id();
        $voucher->save();

        $voucher->delete();

        return redirect()
            ->route('vouchers.index')
            ->with('success', 'Voucher deleted successfully.');
    }

    public function testPrintRefundCheque(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'cheque_date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'cheque_no' => 'nullable|string|max:50',
        ]);

        // Format input cleanly to 2 decimal places as a string to avoid float drift
        $normalizedAmount = number_format((float) $data['amount'], 2, '.', '');
        [$rupeesPart, $centsPart] = explode('.', $normalizedAmount);

        $rupees = (int) $rupeesPart;
        $cents = (int) $centsPart;

        $amountWords = $this->numberToWords($rupees) . ' Rupees';

        if ($cents > 0) {
            $amountWords .= ' and ' . $this->numberToWords($cents) . ' Cents';
        }

        $amountWords .= ' Only';

        // Consistent data structure for the Blade.
        $cheque = (object) [
            'name' => $data['name'],
            'cheque_date' => $data['cheque_date'],
            'cheque_no' => $data['cheque_no'] ?? null,
            'amount' => $normalizedAmount,
        ];

        $pdf = Pdf::loadView('vouchers.test-cheque', compact(
            'cheque',
            'amountWords'
        ));

        // 177mm x 88mm converted to PDF points.
        $pdf->setPaper([0, 0, 249.45, 501.73]);

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="refund-cheque.pdf"');
    }
    private function numberToWords(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $ones = [
            '',
            'One',
            'Two',
            'Three',
            'Four',
            'Five',
            'Six',
            'Seven',
            'Eight',
            'Nine',
            'Ten',
            'Eleven',
            'Twelve',
            'Thirteen',
            'Fourteen',
            'Fifteen',
            'Sixteen',
            'Seventeen',
            'Eighteen',
            'Nineteen',
        ];

        $tens = [
            '',
            '',
            'Twenty',
            'Thirty',
            'Forty',
            'Fifty',
            'Sixty',
            'Seventy',
            'Eighty',
            'Ninety',
        ];

        $convert = function ($n) use (&$convert, $ones, $tens): string {
            if ($n < 20) {
                return $ones[$n];
            }

            if ($n < 100) {
                return $tens[(int) ($n / 10)]
                    . ($n % 10 ? ' ' . $ones[$n % 10] : '');
            }

            if ($n < 1000) {
                return $ones[(int) ($n / 100)] . ' Hundred'
                    . ($n % 100 ? ' ' . $convert($n % 100) : '');
            }

            if ($n < 1000000) {
                return $convert((int) ($n / 1000)) . ' Thousand'
                    . ($n % 1000 ? ' ' . $convert($n % 1000) : '');
            }

            if ($n < 1000000000) {
                return $convert((int) ($n / 1000000)) . ' Million'
                    . ($n % 1000000 ? ' ' . $convert($n % 1000000) : '');
            }

            return $convert((int) ($n / 1000000000)) . ' Billion'
                . ($n % 1000000000 ? ' ' . $convert($n % 1000000000) : '');
        };

        return $convert($number);
    }

    public function printRefundCheque(Voucher $voucher)
    {
        $printRequest = Request::create('/', 'POST', [
            'name' => $voucher->name,
            'cheque_date' => $voucher->cheque_date,
            'amount' => $voucher->amount,
            'cheque_no' => $voucher->cheque_no,
        ]);

        return $this->testPrintRefundCheque($printRequest);
    }
}
