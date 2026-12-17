<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'transaction_no',
        'contract_id',
        'is_self_created',
        'invoice_number',
        'invoice_date',
        'blown_gst_no',
        'blown_gst_state',
        'billing_period_start',
        'billing_period_end',
        'bill_category',
        'bill_type',
        'amount_billed',
        'invoice_file_path',
        'report_measurement_abstract_path',
        'report_material_reconciliation_path',
        'report_checklist_establishment_path',
        'report_site_expansion_path',
        'report_user_attachment_1_path',
        'status',
        'submitted_on',
        'approved_on',
        'paid_on',
        'approved_by',
        'paid_by',
        'rejection_reason',
    ];

    protected $casts = [
        'is_self_created'      => 'boolean',
        'invoice_date'         => 'date',
        'billing_period_start' => 'date',
        'billing_period_end'   => 'date',
        'submitted_on'         => 'date',
        'approved_on'          => 'date',
        'paid_on'              => 'date',
        'amount_billed'        => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $invoice) {
            if (blank($invoice->transaction_no) && $invoice->contract_id) {
                $contract = Contract::with('client')->find($invoice->contract_id);
                if ($contract) {
                    $invoice->transaction_no = $contract->transaction_no
                        ?: $contract->client?->transaction_no
                        ?: $contract->work_order_code;
                }
            }

            if (filled($invoice->blown_gst_no) && blank($invoice->blown_gst_state)) {
                $invoice->blown_gst_state = Admin::resolveGstState($invoice->blown_gst_no);
            }
        });

        static::updating(function (self $invoice) {
            if ($invoice->isDirty('blown_gst_no') && filled($invoice->blown_gst_no)) {
                $invoice->blown_gst_state = Admin::resolveGstState($invoice->blown_gst_no);
            }
        });
    }

    // ── Relationships ──────────────────────────────────────────────────────
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function complianceDocuments(): HasMany
    {
        return $this->hasMany(ComplianceDocument::class);
    }

    public function complianceChecklists(): HasMany
    {
        return $this->hasMany(InvoiceComplianceChecklist::class);
    }

    // ── Helpers ────────────────────────────────────────────────────────────
    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'Submitted' => 'info',
            'Pending_Compliance' => 'warning',
            'Approved' => 'primary',
            'Paid' => 'success',
            'Rejected' => 'danger',
            default => 'gray',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'Pending_Compliance' => 'Pending Compliance',
            default => $this->status,
        };
    }

    public function isEditable(): bool
    {
        return $this->status === 'Submitted';
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['Paid', 'Rejected']);
    }

    /**
     * Returns true if ALL 17 checklist items are 'Yes' or 'NA' (none are 'No').
     * Useful for workflow gates — call this before approving an invoice.
     */
    public function isChecklistCleared(): bool
    {
        $total = count(InvoiceComplianceChecklist::CHECKLIST_ITEMS);

        // Must have all rows filled first
        if ($this->complianceChecklists()->count() < $total) {
            return false;
        }

        // Any 'No' item blocks clearance
        return $this->complianceChecklists()
            ->where('status', 'No')
            ->doesntExist();
    }
}