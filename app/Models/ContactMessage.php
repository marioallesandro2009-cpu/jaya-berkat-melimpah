<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A lead sent through the #contact form. Saved first, emailed second (see
 * App\Http\Controllers\ContactController); "email_failed" marks a lead whose
 * notification email could not be sent. ip / user_agent are personal data: never
 * shown on the public site, only on the admin detail page.
 *
 * @property int $id
 * @property int|null $lead_no
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $company
 * @property string|null $country
 * @property int|null $product_id
 * @property string|null $product_title
 * @property string|null $product_other
 * @property string|null $custom_notes
 * @property string|null $volume
 * @property string $message
 * @property string $locale
 * @property string $status
 * @property bool $email_failed
 * @property Carbon|null $sheet_synced_at
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 */
#[Fillable(['lead_no', 'name', 'email', 'phone', 'company', 'country', 'product_id', 'product_title', 'product_other', 'custom_notes', 'volume', 'message', 'locale', 'status', 'email_failed', 'sheet_synced_at', 'ip', 'user_agent'])]
class ContactMessage extends Model
{
    public const NEW = 'new';

    public const READ = 'read';

    public const STATUSES = [self::NEW => 'Baru', self::READ => 'Dibaca'];

    protected static function booted(): void
    {
        // 1, 2, 3 ... in the order the leads come in (after leads:clear removed them all, it starts at 1 again)
        static::creating(function (self $lead): void {
            $lead->lead_no ??= (int) static::query()->max('lead_no') + 1;
        });
    }

    protected function casts(): array
    {
        return ['email_failed' => 'boolean', 'sheet_synced_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->where('status', self::NEW);
    }

    public function markRead(): void
    {
        if ($this->status !== self::READ) {
            $this->update(['status' => self::READ]);
        }
    }
}
