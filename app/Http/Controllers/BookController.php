<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCover;
use App\Services\BookCoverImageService;
use App\Services\BookCoverService;
use App\Services\MediaStorageService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BookController extends Controller
{
    public function __construct(
        private readonly BookCoverService $bookCoverService,
        private readonly BookCoverImageService $bookCoverImageService,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    // Lay danh sach, loc theo the loai, NXB, trang thai
    public function index(Request $request): JsonResponse|View
    {
        if (! $request->expectsJson()) {
            return view('admin.books.index', [
                'title' => __('Manage Books'),
            ]);
        }

        $query = Book::with(['category', 'covers']);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        }

        if ($request->filled('publisher')) {
            $query->where('publisher', 'like', '%'.$request->input('publisher').'%');
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->latest()->paginate(15),
        ], 200);
    }

    // Them sach moi
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'publisher' => 'required|string|max:255',
            'isbn' => ['nullable', 'string', 'regex:/\A(?:[0-9]{10}|[0-9]{13})\z/', Rule::unique('books', 'isbn')],
            'publish_year' => 'required|integer|min:1900|max:'.now()->year,
            'pages' => 'required|integer|min:1',
            'price' => 'required_without:covers|integer|min:1',
            'stock' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'cover_type' => ['nullable', Rule::in(BookCover::ALLOWED_COVER_TYPES)],
            'is_active' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'covers' => 'nullable|array|min:1',
            'covers.*.cover_type' => ['required', 'string', Rule::in(BookCover::ALLOWED_COVER_TYPES), 'distinct'],
            'covers.*.price' => 'required|integer|min:1',
            'covers.*.stock' => 'required|integer|min:0',
        ]);

        /** @var array<int, array<string, mixed>>|null $covers */
        $covers = $validated['covers'] ?? null;
        unset($validated['covers']);

        $validated['slug'] = Str::slug((string) $validated['title']).'-'.time();

        $newPath = null;
        unset($validated['image']);
        if ($request->hasFile('image')) {
            $imageFile = $request->file('image');
            if ($imageFile instanceof UploadedFile) {
                $newPath = $this->bookCoverImageService->store($imageFile);
                $validated['image'] = $newPath;
            }
        }

        if (is_array($covers) && $covers !== []) {
            $prices = array_map(static fn (array $item): int => (int) $item['price'], $covers);
            $stocks = array_map(static fn (array $item): int => (int) $item['stock'], $covers);

            $validated['price'] = min($prices);
            $validated['stock'] = array_sum($stocks);
            $validated['cover_type'] ??= (string) $covers[0]['cover_type'];
        }

        try {
            $book = DB::transaction(function () use ($validated, $covers): Book {
                if (is_array($covers) && $covers !== []) {
                    $createdBook = Book::withoutDefaultCover(fn (): Book => Book::create($validated));
                    $this->bookCoverService->syncCovers($createdBook, $covers);

                    return $createdBook;
                }

                return Book::create($validated);
            });
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                $this->mediaStorage->delete($newPath);
            }

            throw $exception;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Thêm sách thành công',
            'data' => $book->load(['category', 'covers']),
        ], 201);
    }

    // Lay thong tin 1 cuon sach
    public function show(int|string $id): JsonResponse
    {
        $book = Book::with(['category', 'covers'])->findOrFail($id);

        return response()->json(['status' => 'success', 'data' => $book], 200);
    }

    // Cap nhat thong tin sach
    public function update(Request $request, int|string $id): JsonResponse
    {
        /** @var Book $book */
        $book = Book::findOrFail($id);

        $validated = $request->validate([
            'category_id' => 'sometimes|required|exists:categories,id',
            'title' => 'sometimes|required|string|max:255',
            'author' => 'sometimes|required|string|max:255',
            'publisher' => 'sometimes|required|string|max:255',
            'isbn' => ['sometimes', 'nullable', 'string', 'regex:/\A(?:[0-9]{10}|[0-9]{13})\z/', Rule::unique('books', 'isbn')->ignore($book->id)],
            'publish_year' => 'sometimes|required|integer|min:1900|max:'.now()->year,
            'pages' => 'sometimes|required|integer|min:1',
            'price' => 'sometimes|required|integer|min:1',
            'stock' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'cover_type' => ['nullable', Rule::in(BookCover::ALLOWED_COVER_TYPES)],
            'is_active' => 'nullable|boolean',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'covers' => 'sometimes|required|array|min:1',
            'covers.*.cover_type' => ['required', 'string', Rule::in(BookCover::ALLOWED_COVER_TYPES), 'distinct'],
            'covers.*.price' => 'required|integer|min:1',
            'covers.*.stock' => 'required|integer|min:0',
        ]);

        /** @var array<int, array<string, mixed>>|null $covers */
        $covers = $validated['covers'] ?? null;
        unset($validated['covers']);

        if (isset($validated['title']) && $validated['title'] !== $book->title) {
            $validated['slug'] = Str::slug((string) $validated['title']).'-'.time();
        }

        $oldPath = $book->image;
        $newPath = null;
        unset($validated['image']);
        $imageFile = $request->file('image');
        if ($imageFile instanceof UploadedFile) {
            $newPath = $this->bookCoverImageService->store($imageFile);
            $validated['image'] = $newPath;
        }

        try {
            DB::transaction(function () use ($book, $validated, $covers): void {
                $book->update($validated);

                if (is_array($covers)) {
                    $this->bookCoverService->syncCovers($book, $covers);

                    return;
                }

                $hasLegacyCoverFields = array_key_exists('price', $validated)
                    || array_key_exists('stock', $validated)
                    || array_key_exists('cover_type', $validated);

                if (! $hasLegacyCoverFields) {
                    return;
                }

                $hasPriceOrStock = array_key_exists('price', $validated)
                    || array_key_exists('stock', $validated);
                $legacyType = $validated['cover_type'] ?? null;

                // books.price/stock là giá thấp nhất/tổng các bìa: sách nhiều bìa phải chỉ rõ cover_type
                if ($hasPriceOrStock && $book->covers()->count() > 1
                    && ! $book->covers()->where('cover_type', $legacyType)->exists()) {
                    throw new DomainException('Sách có nhiều loại bìa: gửi cover_type đang có, hoặc dùng covers[] để cập nhật giá và tồn kho.');
                }

                $requestedType = isset($validated['cover_type']) && is_string($validated['cover_type'])
                    ? $validated['cover_type']
                    : null;

                $targetCover = $requestedType !== null
                    ? $book->covers()->where('cover_type', $requestedType)->first()
                    : null;

                if (! $targetCover instanceof BookCover) {
                    $targetCover = $book->covers()->orderBy('id')->first();
                }

                if ($targetCover instanceof BookCover) {
                    if ($requestedType !== null && $book->covers()->count() === 1) {
                        $targetCover->cover_type = $requestedType;
                    }

                    if (array_key_exists('price', $validated)) {
                        $targetCover->price = max(1, (int) $validated['price']);
                    }

                    if (array_key_exists('stock', $validated) && $validated['stock'] !== null) {
                        $targetCover->stock = max(0, (int) $validated['stock']);
                    }

                    $targetCover->save();

                    return;
                }

                $this->bookCoverService->upsertCover(
                    $book,
                    $requestedType ?? BookCover::COVER_PAPERBACK,
                    (int) ($validated['price'] ?? $book->price),
                    (int) ($validated['stock'] ?? $book->stock),
                );
            });
        } catch (DomainException $exception) {
            if ($newPath !== null) {
                $this->mediaStorage->delete($newPath);
            }

            return response()->json([
                'status' => 'error',
                'message' => $exception->getMessage(),
                'errors' => [
                    'covers' => [$exception->getMessage()],
                ],
            ], 422);
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                $this->mediaStorage->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath !== null && is_string($oldPath) && $oldPath !== '') {
            $normalizedOldPath = str_starts_with($oldPath, '/storage/')
                ? substr($oldPath, strlen('/storage/'))
                : $oldPath;
            if (str_contains($oldPath, '.blob.vercel-storage.com/') || str_starts_with($normalizedOldPath, 'books/')) {
                $this->mediaStorage->delete($oldPath);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Cập nhật thành công',
            'data' => $book->fresh(['category', 'covers']),
        ], 200);
    }

    // Doi trang thai hien thi
    public function toggleStatus(int|string $id): JsonResponse
    {
        /** @var Book $book */
        $book = Book::findOrFail($id);
        $book->is_active = ! $book->is_active;
        $book->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Đổi trạng thái hiển thị thành công',
            'data' => ['id' => $book->id, 'is_active' => $book->is_active],
        ], 200);
    }
}
