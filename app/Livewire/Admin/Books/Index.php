<?php

namespace App\Livewire\Admin\Books;

use App\Models\Book;
use App\Models\BookCover;
use App\Models\Category;
use App\Models\StockMovement;
use App\Services\BookCoverImageService;
use App\Services\BookCoverService;
use App\Services\MediaStorageService;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    #[Url(as: 'category', except: '')]
    public string $categoryFilter = '';

    public string $publisherFilter = '';

    public string $statusFilter = 'all';

    public string $stockFilter = 'all';

    // Book create / edit modal state
    public bool $showBookModal = false;

    public ?int $editingBookId = null;

    public string $title = '';

    public string $author = '';

    public string $category_id = '';

    public string $publisher = '';

    public int|string $publish_year = '';

    public int|string $pages = '';

    public string $isbn = '';

    public string $description = '';

    public bool $is_active = true;

    public mixed $coverImage = null;

    public ?string $existingCoverUrl = null;

    /** @var array<int, array{id: int|null, cover_type: string, price: int|string, stock: int|string, can_delete: bool}> */
    public array $covers = [];

    // Atomic stock import modal state (QT-02)
    public bool $showImportModal = false;

    public ?int $importingBookId = null;

    public string $importingBookTitle = '';

    public ?int $importCoverId = null;

    public int|string $importQuantity = 10;

    public string $importNote = '';

    public ?string $feedbackMessage = null;

    public string $feedbackType = 'success';

    public function mount(): void
    {
        Gate::authorize('admin');

        if ($this->categoryFilter === '') {
            return;
        }

        // BUG-22: Ưu tiên tìm theo slug trước để slug toàn chữ số (vd "2024") không bị hiểu nhầm là ID
        $matchedCategory = Category::query()
            ->where('slug', $this->categoryFilter)
            ->first(['id']);

        if (! $matchedCategory instanceof Category && ctype_digit($this->categoryFilter)) {
            $matchedCategory = Category::query()
                ->whereKey((int) $this->categoryFilter)
                ->first(['id']);
        }

        $this->categoryFilter = $matchedCategory instanceof Category
            ? (string) $matchedCategory->id
            : '';
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatingPublisherFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStockFilter(): void
    {
        $this->resetPage();
    }

    public function setStockFilter(string $filter): void
    {
        Gate::authorize('admin');

        if (! in_array($filter, ['all', 'low_stock', 'out_of_stock'], true)) {
            return;
        }

        $this->stockFilter = $filter;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        Gate::authorize('admin');

        $this->search = '';
        $this->categoryFilter = '';
        $this->publisherFilter = '';
        $this->statusFilter = 'all';
        $this->stockFilter = 'all';
        $this->resetPage();
    }

    public function dismissFeedback(): void
    {
        Gate::authorize('admin');

        $this->feedbackMessage = null;
    }

    public function openCreateModal(): void
    {
        Gate::authorize('admin');

        $this->resetValidation();
        $this->resetBookForm();
        $this->publish_year = (string) now()->year;
        $this->is_active = true;
        $this->covers = [[
            'id' => null,
            'cover_type' => BookCover::COVER_PAPERBACK,
            'price' => '',
            'stock' => 0,
            'can_delete' => true,
        ]];
        $this->showBookModal = true;
    }

    public function openEditModal(int $bookId): void
    {
        Gate::authorize('admin');

        /** @var Book $book */
        $book = Book::query()->with('covers')->findOrFail($bookId);

        $this->resetValidation();
        $this->editingBookId = $book->id;
        $this->title = $book->title;
        $this->author = $book->author;
        $this->category_id = (string) $book->category_id;
        $this->publisher = $book->publisher;
        $this->publish_year = (string) $book->publish_year;
        $this->pages = (string) $book->pages;
        $this->isbn = (string) ($book->isbn ?? '');
        $this->description = (string) ($book->description ?? '');
        $this->is_active = (bool) $book->is_active;
        $this->coverImage = null;
        $this->existingCoverUrl = $book->coverUrl();

        if ($book->covers->isEmpty()) {
            $rawCoverType = $book->getAttribute('cover_type');
            $defaultType = is_string($rawCoverType) && in_array($rawCoverType, BookCover::ALLOWED_COVER_TYPES, true)
                ? $rawCoverType
                : BookCover::COVER_PAPERBACK;

            $this->covers = [[
                'id' => null,
                'cover_type' => $defaultType,
                'price' => $book->price,
                'stock' => $book->stock,
                'can_delete' => true,
            ]];
        } else {
            $this->covers = $book->covers
                ->map(static fn (BookCover $cover): array => [
                    'id' => $cover->id,
                    'cover_type' => $cover->cover_type,
                    'price' => $cover->price,
                    'stock' => $cover->stock,
                    'can_delete' => $cover->canBeDeleted(),
                ])
                ->values()
                ->all();
        }

        $this->showBookModal = true;
    }

    public function closeBookModal(): void
    {
        Gate::authorize('admin');

        $this->showBookModal = false;
        $this->resetValidation();
        $this->resetBookForm();
    }

    public function addCoverRow(): void
    {
        Gate::authorize('admin');

        $usedTypes = array_map(
            static fn (array $row): string => $row['cover_type'],
            $this->covers,
        );

        foreach (BookCover::ALLOWED_COVER_TYPES as $allowedType) {
            if (! in_array($allowedType, $usedTypes, true)) {
                $this->covers[] = [
                    'id' => null,
                    'cover_type' => $allowedType,
                    'price' => '',
                    'stock' => 0,
                    'can_delete' => true,
                ];

                return;
            }
        }
    }

    public function removeCoverRow(int $index): void
    {
        Gate::authorize('admin');

        if (! isset($this->covers[$index])) {
            return;
        }

        if (count($this->covers) <= 1) {
            $this->addError('covers', __('A book must have at least one cover variant.'));

            return;
        }

        if (! $this->covers[$index]['can_delete']) {
            $this->addError('covers', __('Cannot remove a cover variant that already has orders or stock history.'));

            return;
        }

        unset($this->covers[$index]);
        $this->covers = array_values($this->covers);
    }

    public function saveBook(BookCoverService $bookCoverService, BookCoverImageService $bookCoverImageService, MediaStorageService $mediaStorage): void
    {
        Gate::authorize('admin');

        $this->resetValidation();

        $trimmedTitle = trim((string) preg_replace('/\s+/', ' ', $this->title));
        $trimmedAuthor = trim((string) preg_replace('/\s+/', ' ', $this->author));
        $trimmedPublisher = trim((string) preg_replace('/\s+/', ' ', $this->publisher));
        $trimmedDescription = trim($this->description);
        $rawNormalizedIsbn = str_replace(['-', ' '], '', trim($this->isbn));

        $this->title = $trimmedTitle;
        $this->author = $trimmedAuthor;
        $this->publisher = $trimmedPublisher;
        $this->description = $trimmedDescription;
        $this->isbn = $rawNormalizedIsbn;

        $normalizedIsbn = $rawNormalizedIsbn !== '' ? $rawNormalizedIsbn : null;
        $normalizedDescription = $trimmedDescription !== '' ? $trimmedDescription : null;

        $uniqueIsbnRule = Rule::unique('books', 'isbn');
        if ($this->editingBookId !== null) {
            $uniqueIsbnRule = $uniqueIsbnRule->ignore($this->editingBookId);
        }

        Validator::make([
            'title' => $trimmedTitle,
            'author' => $trimmedAuthor,
            'category_id' => $this->category_id,
            'publisher' => $trimmedPublisher,
            'publish_year' => $this->publish_year,
            'pages' => $this->pages,
            'isbn' => $normalizedIsbn,
            'description' => $normalizedDescription,
            'is_active' => $this->is_active,
            'coverImage' => $this->coverImage,
            'covers' => $this->covers,
        ], [
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'publisher' => ['required', 'string', 'max:255'],
            'publish_year' => ['required', 'integer', 'min:1900', 'max:'.now()->year],
            'pages' => ['required', 'integer', 'min:1'],
            'isbn' => ['nullable', 'string', 'regex:/\A(?:[0-9]{10}|[0-9]{13})\z/', $uniqueIsbnRule],
            'description' => ['nullable', 'string', 'max:10000'],
            'is_active' => ['boolean'],
            'coverImage' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'covers' => ['required', 'array', 'min:1'],
            'covers.*.cover_type' => ['required', 'string', Rule::in(BookCover::ALLOWED_COVER_TYPES), 'distinct'],
            'covers.*.price' => ['required', 'integer', 'min:1'],
            'covers.*.stock' => ['required', 'integer', 'min:0'],
        ], [
            'title.required' => __('Book title is required.'),
            'title.max' => __('Book title may not exceed :max characters.'),
            'author.required' => __('Author is required.'),
            'author.max' => __('Author may not exceed :max characters.'),
            'category_id.required' => __('Category is required.'),
            'category_id.integer' => __('Selected category does not exist.'),
            'category_id.exists' => __('Selected category does not exist.'),
            'publisher.required' => __('Publisher is required.'),
            'publisher.max' => __('Publisher may not exceed :max characters.'),
            'publish_year.required' => __('Publish year is required.'),
            'publish_year.integer' => __('Publish year must be a valid year.'),
            'publish_year.min' => __('Publish year must be at least :min.'),
            'publish_year.max' => __('Publish year may not exceed :max.'),
            'pages.required' => __('Page count is required.'),
            'pages.integer' => __('Page count must be an integer.'),
            'pages.min' => __('Page count must be at least :min.'),
            'isbn.regex' => __('ISBN must be 10 or 13 digits.'),
            'isbn.unique' => __('This ISBN already exists.'),
            'coverImage.image' => __('Cover file must be an image.'),
            'coverImage.mimes' => __('Cover image must be JPEG, PNG, JPG, or WEBP.'),
            'coverImage.max' => __('Cover image may not exceed 2 MB.'),
            'covers.required' => __('A book must have at least one cover variant.'),
            'covers.min' => __('A book must have at least one cover variant.'),
            'covers.*.cover_type.required' => __('Cover type is required.'),
            'covers.*.cover_type.in' => __('Selected cover type is invalid.'),
            'covers.*.cover_type.distinct' => __('Cover types cannot be duplicated.'),
            'covers.*.price.required' => __('Price is required.'),
            'covers.*.price.integer' => __('Price must be an integer.'),
            'covers.*.price.min' => __('Price must be greater than 0.'),
            'covers.*.stock.required' => __('Stock quantity is required.'),
            'covers.*.stock.integer' => __('Stock quantity must be an integer.'),
            'covers.*.stock.min' => __('Stock quantity cannot be negative.'),
        ])->validate();

        /** @var list<array{cover_type: string, price: int, stock: int}> $normalizedCovers */
        $normalizedCovers = [];
        foreach ($this->covers as $row) {
            $normalizedCovers[] = [
                'cover_type' => $row['cover_type'],
                'price' => (int) $row['price'],
                'stock' => (int) $row['stock'],
            ];
        }

        if ($normalizedCovers === []) {
            $this->addError('covers', __('A book must have at least one cover variant.'));

            return;
        }

        $prices = array_map(static fn (array $item): int => $item['price'], $normalizedCovers);
        $stocks = array_map(static fn (array $item): int => $item['stock'], $normalizedCovers);
        $minPrice = min($prices);
        $totalStock = array_sum($stocks);
        $primaryCoverType = $normalizedCovers[0]['cover_type'];

        $newPath = null;
        if ($this->coverImage instanceof UploadedFile) {
            $newPath = $bookCoverImageService->store($this->coverImage);
        }

        $oldPath = null;
        $isEditing = $this->editingBookId !== null;

        try {
            DB::transaction(function () use (
                $bookCoverService,
                $trimmedTitle,
                $trimmedAuthor,
                $trimmedPublisher,
                $normalizedDescription,
                $normalizedIsbn,
                $minPrice,
                $totalStock,
                $primaryCoverType,
                $normalizedCovers,
                $newPath,
                &$oldPath,
                $isEditing,
            ): void {
                $attributes = [
                    'category_id' => (int) $this->category_id,
                    'title' => $trimmedTitle,
                    'author' => $trimmedAuthor,
                    'publisher' => $trimmedPublisher,
                    'publish_year' => (int) $this->publish_year,
                    'pages' => (int) $this->pages,
                    'isbn' => $normalizedIsbn,
                    'description' => $normalizedDescription,
                    'price' => $minPrice,
                    'stock' => $totalStock,
                    'cover_type' => $primaryCoverType,
                    'is_active' => $this->is_active,
                ];

                if ($newPath !== null) {
                    $attributes['image'] = $newPath;
                }

                if (! $isEditing) {
                    $attributes['slug'] = $this->generateUniqueSlug($trimmedTitle);

                    $createdBook = Book::withoutDefaultCover(
                        static fn (): Book => Book::query()->create($attributes)
                    );
                    $bookCoverService->syncCovers($createdBook, $normalizedCovers);

                    return;
                }

                /** @var Book $book */
                $book = Book::query()->findOrFail((int) $this->editingBookId);
                $oldPath = $book->image;

                if ($book->title !== $trimmedTitle) {
                    $attributes['slug'] = $this->generateUniqueSlug($trimmedTitle, $book->id);
                }

                $book->update($attributes);
                $bookCoverService->syncCovers($book, $normalizedCovers);
            });
        } catch (DomainException|InvalidArgumentException $exception) {
            if ($newPath !== null) {
                $mediaStorage->delete($newPath);
            }

            $this->addError('covers', $exception->getMessage());

            return;
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                $mediaStorage->delete($newPath);
            }

            throw $exception;
        }

        if ($newPath !== null && is_string($oldPath) && $oldPath !== '') {
            $normalizedOldPath = str_starts_with($oldPath, '/storage/')
                ? substr($oldPath, strlen('/storage/'))
                : $oldPath;

            if (str_contains($oldPath, '.blob.vercel-storage.com/') || str_starts_with($normalizedOldPath, 'books/')) {
                $mediaStorage->delete($oldPath);
            }
        }

        $this->showBookModal = false;
        $this->resetBookForm();

        $this->flashFeedback(
            $isEditing ? __('Book updated successfully.') : __('Book created successfully.'),
            'success'
        );
    }

    public function toggleBookStatus(int $bookId): void
    {
        Gate::authorize('admin');

        /** @var Book $book */
        $book = Book::query()->findOrFail($bookId);
        $book->is_active = ! $book->is_active;
        $book->save();

        $message = $book->is_active
            ? __('Book ":title" is now visible.', ['title' => $book->title])
            : __('Book ":title" has been hidden from customers.', ['title' => $book->title]);

        $this->flashFeedback($message, $book->is_active ? 'success' : 'warning');
    }

    public function openImportModal(int $bookId, ?int $coverId = null): void
    {
        Gate::authorize('admin');

        /** @var Book $book */
        $book = Book::query()->with('covers')->findOrFail($bookId);

        $this->resetValidation();
        $this->importingBookId = $book->id;
        $this->importingBookTitle = $book->title;
        $this->importQuantity = 10;
        $this->importNote = '';

        if ($coverId !== null && $book->covers->contains('id', $coverId)) {
            $this->importCoverId = $coverId;
        } else {
            $firstCover = $book->covers->first();
            $this->importCoverId = $firstCover instanceof BookCover ? $firstCover->id : null;
        }

        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        Gate::authorize('admin');

        $this->showImportModal = false;
        $this->resetValidation();
        $this->reset(['importingBookId', 'importingBookTitle', 'importCoverId', 'importNote']);
        $this->importQuantity = 10;
    }

    public function importStock(BookCoverService $bookCoverService): void
    {
        Gate::authorize('admin');

        $this->resetValidation();

        Validator::make([
            'importingBookId' => $this->importingBookId,
            'importCoverId' => $this->importCoverId,
            'importQuantity' => $this->importQuantity,
            'importNote' => trim($this->importNote) !== '' ? trim($this->importNote) : null,
        ], [
            'importingBookId' => ['required', 'integer', 'exists:books,id'],
            'importCoverId' => ['required', 'integer', 'exists:book_covers,id'],
            'importQuantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'importNote' => ['nullable', 'string', 'max:255'],
        ], [
            'importCoverId.required' => __('Please select a cover variant to import.'),
            'importCoverId.exists' => __('Selected cover variant does not exist.'),
            'importQuantity.required' => __('Import quantity is required.'),
            'importQuantity.integer' => __('Import quantity must be an integer.'),
            'importQuantity.min' => __('Import quantity must be at least 1.'),
            'importQuantity.max' => __('Import quantity may not exceed :max.'),
            'importNote.max' => __('Import note may not exceed :max characters.'),
        ])->validate();

        /** @var BookCover $cover */
        $cover = BookCover::query()->findOrFail((int) $this->importCoverId);

        if ((int) $cover->book_id !== (int) $this->importingBookId) {
            $this->addError('importCoverId', __('Selected cover variant does not belong to this book.'));

            return;
        }

        $quantity = (int) $this->importQuantity;
        $note = trim($this->importNote);
        $actorId = Auth::id();

        $updatedCover = $bookCoverService->adjustStock(
            (int) $cover->id,
            $quantity,
            'import',
            null,
            is_numeric($actorId) ? (int) $actorId : null,
            $note !== '' ? $note : null,
        );

        $bookTitle = $this->importingBookTitle;
        $this->closeImportModal();

        $this->flashFeedback(
            __('Imported +:qty for ":title" (:cover). Current stock: :stock.', [
                'qty' => $quantity,
                'title' => $bookTitle,
                'cover' => $updatedCover->coverLabel(),
                'stock' => $updatedCover->stock,
            ]),
            'success'
        );
    }

    public function render(): View
    {
        Gate::authorize('admin');

        $trimmedSearch = trim($this->search);
        $normalizedIsbnSearch = str_replace(['-', ' '], '', $trimmedSearch);

        $booksQuery = Book::query()
            ->with(['category', 'covers'])
            ->when($trimmedSearch !== '', function ($query) use ($trimmedSearch, $normalizedIsbnSearch): void {
                $query->where(function ($q) use ($trimmedSearch, $normalizedIsbnSearch): void {
                    $q->where('title', 'like', '%'.$trimmedSearch.'%')
                        ->orWhere('author', 'like', '%'.$trimmedSearch.'%')
                        ->orWhere('isbn', 'like', '%'.$trimmedSearch.'%');

                    if ($normalizedIsbnSearch !== '' && $normalizedIsbnSearch !== $trimmedSearch) {
                        $q->orWhere('isbn', 'like', '%'.$normalizedIsbnSearch.'%');
                    }
                });
            })
            ->when($this->categoryFilter !== '' && ctype_digit($this->categoryFilter), function ($query): void {
                $query->where('category_id', (int) $this->categoryFilter);
            })
            ->when(trim($this->publisherFilter) !== '', function ($query): void {
                $query->where('publisher', trim($this->publisherFilter));
            })
            ->when($this->statusFilter === 'active', function ($query): void {
                $query->where('is_active', true);
            })
            ->when($this->statusFilter === 'inactive', function ($query): void {
                $query->where('is_active', false);
            })
            ->when($this->stockFilter === 'low_stock', function ($query): void {
                $query->whereHas('covers', static fn ($q) => $q->lowStock());
            })
            ->when($this->stockFilter === 'out_of_stock', function ($query): void {
                $query->whereHas('covers', static fn ($q) => $q->outOfStock());
            });

        /** @var LengthAwarePaginator<int, Book> $books */
        $books = $booksQuery->orderByDesc('id')->paginate(12);

        $totalBooks = Book::query()->count();
        $activeBooks = Book::query()->where('is_active', true)->count();
        $hiddenBooks = Book::query()->where('is_active', false)->count();
        $lowStockVariantsCount = BookCover::query()->lowStock()->count();
        $outOfStockVariantsCount = BookCover::query()->outOfStock()->count();
        $lowStockBooksCount = Book::query()->whereHas('covers', static fn ($q) => $q->lowStock())->count();
        $outOfStockBooksCount = Book::query()->whereHas('covers', static fn ($q) => $q->outOfStock())->count();

        $categories = Category::query()->orderBy('name')->get();
        $publishers = Book::query()
            ->whereNotNull('publisher')
            ->where('publisher', '!=', '')
            ->distinct()
            ->orderBy('publisher')
            ->pluck('publisher');

        $importingBook = null;
        $importingMovements = collect();
        if ($this->showImportModal && $this->importingBookId !== null) {
            $importingBook = Book::query()->with('covers')->find($this->importingBookId);
            if ($importingBook instanceof Book) {
                $importingMovements = StockMovement::query()
                    ->with(['bookCover', 'user'])
                    ->where('book_id', $importingBook->id)
                    ->latest('id')
                    ->limit(5)
                    ->get();
            }
        }

        return view('livewire.admin.books.index', [
            'books' => $books,
            'categories' => $categories,
            'publishers' => $publishers,
            'totalBooks' => $totalBooks,
            'activeBooks' => $activeBooks,
            'hiddenBooks' => $hiddenBooks,
            'lowStockVariantsCount' => $lowStockVariantsCount,
            'outOfStockVariantsCount' => $outOfStockVariantsCount,
            'lowStockBooksCount' => $lowStockBooksCount,
            'outOfStockBooksCount' => $outOfStockBooksCount,
            // Ngưỡng "Sắp hết hàng" (BR-17): đọc một lần rồi dùng cho cả bảng và modal nhập kho
            'lowStockThreshold' => BookCover::lowStockThreshold(),
            'importingBook' => $importingBook,
            'importingMovements' => $importingMovements,
            'hasActiveFilters' => $trimmedSearch !== ''
                || $this->categoryFilter !== ''
                || trim($this->publisherFilter) !== ''
                || $this->statusFilter !== 'all'
                || $this->stockFilter !== 'all',
        ]);
    }

    private function generateUniqueSlug(string $title, ?int $ignoreBookId = null): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'sach';
        }

        $candidate = $base;
        $suffix = 2;

        while (
            Book::query()
                ->where('slug', $candidate)
                ->when($ignoreBookId !== null, static fn ($q) => $q->where('id', '!=', $ignoreBookId))
                ->exists()
        ) {
            $candidate = "{$base}-{$suffix}";
            $suffix++;
        }

        return $candidate;
    }

    private function resetBookForm(): void
    {
        $this->reset([
            'editingBookId',
            'title',
            'author',
            'category_id',
            'publisher',
            'publish_year',
            'pages',
            'isbn',
            'description',
            'coverImage',
            'existingCoverUrl',
            'covers',
        ]);
        $this->is_active = true;
    }

    private function flashFeedback(string $message, string $type = 'success'): void
    {
        $this->feedbackMessage = $message;
        $this->feedbackType = $type;
    }
}
