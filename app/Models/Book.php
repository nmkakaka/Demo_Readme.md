<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    private static bool $skipDefaultCoverCreation = false;

    protected $fillable = [
        'category_id',
        'title',
        'slug',
        'author',
        'publisher',
        'isbn',
        'publish_year',
        'pages',
        'price',
        'stock',
        'description',
        'image',
        'cover_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'publish_year' => 'integer',
            'pages' => 'integer',
            'price' => 'integer',
            'stock' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (self $book): void {
            if (self::$skipDefaultCoverCreation || $book->covers()->exists()) {
                return;
            }

            $rawCoverType = $book->getAttribute('cover_type');
            $coverType = is_string($rawCoverType) && in_array($rawCoverType, BookCover::ALLOWED_COVER_TYPES, true)
                ? $rawCoverType
                : BookCover::COVER_PAPERBACK;

            $book->covers()->create([
                'cover_type' => $coverType,
                'price' => (int) $book->price,
                'stock' => (int) ($book->stock ?? 0),
            ]);
        });
    }

    /**
     * Tạm tắt tự động tạo book_cover mặc định trong một khối xử lý (khi truyền danh sách covers riêng).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutDefaultCover(callable $callback): mixed
    {
        $previous = self::$skipDefaultCoverCreation;
        self::$skipDefaultCoverCreation = true;

        try {
            return $callback();
        } finally {
            self::$skipDefaultCoverCreation = $previous;
        }
    }

    /**
     * Đồng bộ giá thấp nhất, tổng tồn kho và loại bìa đại diện từ bảng book_covers sang bảng books.
     */
    public static function syncSummaryForBookId(int $bookId): void
    {
        $covers = BookCover::query()
            ->where('book_id', $bookId)
            ->orderBy('id')
            ->get(['cover_type', 'price', 'stock']);

        if ($covers->isEmpty()) {
            return;
        }

        $minPrice = (int) $covers->min('price');
        $totalStock = (int) $covers->sum('stock');

        $currentCoverType = self::query()
            ->whereKey($bookId)
            ->value('cover_type');

        $coverTypes = $covers->pluck('cover_type')->all();
        /** @var BookCover $firstCover */
        $firstCover = $covers->first();
        $resolvedCoverType = is_string($currentCoverType)
            && in_array($currentCoverType, $coverTypes, true)
            && in_array($currentCoverType, BookCover::ALLOWED_COVER_TYPES, true)
            ? $currentCoverType
            : $firstCover->cover_type;

        if (! in_array($resolvedCoverType, BookCover::ALLOWED_COVER_TYPES, true)) {
            $resolvedCoverType = BookCover::COVER_PAPERBACK;
        }

        // Cập nhật trực tiếp bằng query builder để không kích hoạt lại Eloquent events
        self::query()
            ->whereKey($bookId)
            ->update([
                'price' => $minPrice,
                'stock' => $totalStock,
                'cover_type' => $resolvedCoverType,
            ]);
    }

    public function syncSummaryFromCovers(): void
    {
        self::syncSummaryForBookId($this->id);
        $this->refresh();
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<BookCover, $this>
     */
    public function covers(): HasMany
    {
        return $this->hasMany(BookCover::class)->orderBy('id');
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<BookRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(BookRating::class);
    }

    /**
     * Điểm trung bình từ dữ liệu đã nạp sẵn (`withAvg('ratings', 'rating')` hoặc `with('ratings')`).
     * Trả 0.0 khi chưa nạp sẵn để tránh phát sinh truy vấn N+1 trong danh sách (BUG-18, NFR-PERF-02).
     */
    public function averageRating(): float
    {
        if (array_key_exists('ratings_avg_rating', $this->attributes)) {
            $raw = $this->attributes['ratings_avg_rating'];

            return is_numeric($raw) ? round((float) $raw, 1) : 0.0;
        }

        if ($this->relationLoaded('ratings')) {
            $avg = $this->ratings->avg('rating');

            return is_numeric($avg) ? round((float) $avg, 1) : 0.0;
        }

        return 0.0;
    }

    /**
     * Số lượt đánh giá từ dữ liệu đã nạp sẵn (`withCount('ratings')` hoặc `with('ratings')`).
     * Trả 0 khi chưa nạp sẵn để tránh phát sinh truy vấn N+1 trong danh sách (BUG-18, NFR-PERF-02).
     */
    public function ratingsCount(): int
    {
        if (array_key_exists('ratings_count', $this->attributes)) {
            $raw = $this->attributes['ratings_count'];

            return is_numeric($raw) ? (int) $raw : 0;
        }

        if ($this->relationLoaded('ratings')) {
            return $this->ratings->count();
        }

        return 0;
    }

    /**
     * Lấy khoảng giá nhỏ nhất và lớn nhất từ các biến thể đã nạp sẵn.
     *
     * @return array{min: int, max: int}
     */
    public function priceRange(): array
    {
        $fallbackPrice = (int) $this->price;

        if ($this->relationLoaded('covers') && $this->covers->isNotEmpty()) {
            $rawMin = $this->covers->min('price');
            $rawMax = $this->covers->max('price');

            return [
                'min' => is_numeric($rawMin) ? (int) $rawMin : $fallbackPrice,
                'max' => is_numeric($rawMax) ? (int) $rawMax : $fallbackPrice,
            ];
        }

        return [
            'min' => $fallbackPrice,
            'max' => $fallbackPrice,
        ];
    }

    /**
     * Lấy tổng tồn kho từ các biến thể đã nạp sẵn (tránh N+1).
     */
    public function totalStock(): int
    {
        if ($this->relationLoaded('covers') && $this->covers->isNotEmpty()) {
            return (int) $this->covers->sum('stock');
        }

        return (int) $this->stock;
    }

    /**
     * Lấy danh sách nhãn loại bìa tiếng Việt của sách.
     */
    public function coverLabelsText(): string
    {
        if ($this->relationLoaded('covers') && $this->covers->isNotEmpty()) {
            $labels = $this->covers
                ->map(static fn (BookCover $cover): string => $cover->coverLabel())
                ->unique()
                ->values()
                ->implode(', ');

            if ($labels !== '') {
                return $labels;
            }
        }

        $rawCoverType = $this->getAttribute('cover_type');

        return BookCover::labelForType(is_string($rawCoverType) ? $rawCoverType : null);
    }

    /**
     * Lấy đường dẫn ảnh bìa sách.
     */
    public function coverUrl(): string
    {
        if (is_string($this->image) && (str_starts_with($this->image, 'https://') || str_starts_with($this->image, 'http://'))) {
            return $this->image;
        }

        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return Storage::disk('public')->url($this->image);
        }

        $demo = 'images/demo/'.$this->slug.'.svg';

        if (file_exists(public_path($demo))) {
            return asset($demo);
        }

        return asset('images/book-placeholder.svg');
    }

    /**
     * Chỉ lấy sách và danh mục đang được hiển thị.
     *
     * @param  Builder<Book>  $query
     */
    public function scopeVisibleToCustomers(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('category', function (Builder $q): void {
                $q->where('is_active', true);
            });
    }

    /**
     * @return HasMany<WishlistItem, $this>
     */
    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function wishlistedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'wishlist_items')
            ->withTimestamps();
    }
}
