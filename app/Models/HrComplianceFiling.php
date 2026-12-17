<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrComplianceFiling extends Model
{
    public const DOCUMENT_TYPES = [
        'epf_challan_ecr'  => 'EPF Challan with ECR',
        'esic_challan'     => 'ESIC Challan',
        'professional_tax' => 'Professional Tax (PT)',
        'glwf_society'     => 'GLWF (Gujarat Labour Welfare Fund) / Society Registration',
    ];

    protected $fillable = [
        'contract_id',
        'month',
        'year',
        'document_type',
        'challan_number',
        'challan_date',
        'amount',
        'file_path',
        'status',
        'remarks',
        'uploaded_by',
    ];

    protected $casts = [
        'month'        => 'integer',
        'year'         => 'integer',
        'challan_date' => 'date',
        'amount'       => 'decimal:2',
    ];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function getDocumentLabelAttribute(): string
    {
        return self::DOCUMENT_TYPES[$this->document_type]
            ?? ucwords(str_replace('_', ' ', $this->document_type));
    }
}
