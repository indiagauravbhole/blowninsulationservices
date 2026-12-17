<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    protected $fillable = [
        // Identifiers
        'transaction_no',
        'job_no',

        // Establishment General Info
        'name',
        'date_of_joining',
        'address',
        'country',
        'state',
        'district',
        'taluka',
        'village',
        'pincode',
        'location_manual_entry',

        // Contact Person 1 & 2
        'contact_person',
        'mobile',
        'email',
        'contact_person_2',
        'mobile_2',
        'email_2',

        // Principal Employer Details
        'principal_employer_name',
        'principal_employer_address',
        'principal_employer_country',
        'principal_employer_state',
        'principal_employer_district',
        'principal_employer_taluka',
        'principal_employer_village',
        'principal_employer_pincode',
        'principal_employer_location_manual_entry',

        // Work Order, Unit & GST Details
        'gst_no',
        'gst_state',
        'gst_address_details',
        'work_order_code',
        'vendor_code',
        'work_order_from',
        'work_order_to',
        'unit_code',
        'unit_name',
        'nature_of_work',

        // Documents & Attachments
        'purchase_order_no',
        'purchase_order_path',

        'pan_document_path',
        'pan_document_mode',
        'pan_document_text',

        'gst_certificate_path',
        'gst_certificate_mode',
        'gst_certificate_text',

        'doc_user_attachment_1_mode',
        'doc_user_attachment_1_path',
        'doc_user_attachment_1_text',

        'doc_user_attachment_2_mode',
        'doc_user_attachment_2_path',
        'doc_user_attachment_2_text',

        'doc_user_attachment_3_mode',
        'doc_user_attachment_3_path',
        'doc_user_attachment_3_text',
    ];

    protected $casts = [
        'date_of_joining'                          => 'date',
        'work_order_from'                          => 'date',
        'work_order_to'                            => 'date',
        'location_manual_entry'                    => 'boolean',
        'principal_employer_location_manual_entry' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $client) {
            if (blank($client->job_no)) {
                $client->job_no = self::generateNextJobNo();
            }

            if (blank($client->transaction_no)) {
                $client->transaction_no = self::generateNextTransactionNo();
            }

            if (filled($client->gst_no) && blank($client->gst_state)) {
                $client->gst_state = Admin::resolveGstState($client->gst_no);
            }
        });

        static::updating(function (self $client) {
            if ($client->isDirty('gst_no') && filled($client->gst_no)) {
                $client->gst_state = Admin::resolveGstState($client->gst_no);
            }
        });
    }

    public static function generateNextJobNo(): string
    {
        $maxSeq = 0;
        self::withTrashed()
            ->whereNotNull('job_no')
            ->pluck('job_no')
            ->each(function (string $val) use (&$maxSeq) {
                if (preg_match('/(\d+)$/', $val, $m)) {
                    $maxSeq = max($maxSeq, (int) $m[1]);
                }
            });

        return 'JOB-' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }

    public static function generateNextTransactionNo(): string
    {
        $maxSeq = 0;
        self::withTrashed()
            ->whereNotNull('transaction_no')
            ->pluck('transaction_no')
            ->each(function (string $val) use (&$maxSeq) {
                if (preg_match('/(\d+)$/', $val, $m)) {
                    $maxSeq = max($maxSeq, (int) $m[1]);
                }
            });

        return 'TXN-' . str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }
}