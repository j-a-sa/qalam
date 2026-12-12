<?php

namespace QalamImageOptimizer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ImageFile extends Model
{
    protected $table = 'qalam_image_files';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }

    public function removeDerivatives(): void
    {
        Storage::disk('uploads')->delete(array_filter([$this->webp, $this->avif]));
    }

    public function savedBytes(): int
    {
        $best = min(array_filter([$this->bytes, $this->webp_bytes, $this->avif_bytes]) ?: [$this->bytes]);

        return max(0, (int) $this->original_bytes - (int) $best);
    }
}
