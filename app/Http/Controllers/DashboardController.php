<?php

namespace App\Http\Controllers;

use App\Actions\LogoutOtherSessions;
use App\Concerns\ProfileValidationRules;
use App\Models\Address;
use App\Models\BookCover;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $orders = $user->orders()
            ->with(['items.book'])
            ->latest('id')
            ->get()
            ->map(function (Order $order): array {
                $statusLabel = match ($order->status) {
                    Order::STATUS_PENDING => 'Pending',
                    Order::STATUS_CONFIRMED => 'Confirmed',
                    Order::STATUS_SHIPPING => 'Shipping',
                    Order::STATUS_COMPLETED => 'Completed',
                    default => 'Cancelled',
                };

                $paymentStatusLabel = $order->isBankQr()
                    ? match ($order->payment_status) {
                        'paid' => 'Paid',
                        'unpaid' => 'Unpaid',
                        default => $order->paymentStatusLabel(),
                    }
                : null;

                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'status_key' => $order->status,
                    'status_label' => $statusLabel,
                    'payment_status_label' => $paymentStatusLabel,
                    'total' => $order->total,
                    'detail_url' => route('orders.show', $order->code),
                    'items' => $order->items->map(function (OrderItem $item): array {
                        $book = $item->book;
                        $coverType = match ($item->cover_type) {
                            'paperback', 'soft' => 'Paperback',
                            'hardcover', 'hard' => 'Hardcover',
                            default => BookCover::labelForType($item->cover_type),
                        };

                        return [
                            'title' => $item->book_title,
                            'publisher' => $book->publisher ?? '',
                            'cover_type' => $coverType,
                            'price' => $item->unit_price,
                            'qty' => $item->quantity,
                            'url' => $book ? route('books.show', $book->slug) : route('books.index'),
                            'cover_url' => $book ? $book->coverUrl() : asset('images/book-placeholder.svg'),
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();

        $profile = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'avatar_url' => $user->avatarUrl(),
        ];

        $addresses = $user->addresses()
            ->orderByDesc('is_default')
            ->latest('id')
            ->get()
            ->map(function (Address $address): array {
                $parts = array_filter([
                    $address->street,
                    $address->ward,
                    $address->district,
                    $address->province,
                ]);

                return [
                    'id' => $address->id,
                    'name' => $address->recipient_name,
                    'recipient_name' => $address->recipient_name,
                    'phone' => $address->phone,
                    'province' => $address->province,
                    'district' => $address->district,
                    'ward' => $address->ward,
                    'street' => $address->street,
                    'line' => implode(', ', $parts),
                    'default' => (bool) $address->is_default,
                ];
            })
            ->values()
            ->all();

        return view('dashboard', [
            'orders' => $orders,
            'profile' => $profile,
            'addresses' => $addresses,
        ]);
    }

    public function updateProfile(Request $request, MediaStorageService $mediaStorage): RedirectResponse
    {
        $request->session()->flash('dashboard_tab', 'ho-so');

        /** @var User $user */
        $user = $request->user();

        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);

        $validated = $request->validate([
            'name' => $this->nameRules(),
            'phone' => $this->phoneRules(),
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'phone.regex' => __('The phone number must have 10 digits and start with 03, 05, 07, 08 or 09.'),
        ]);

        if ($request->hasFile('avatar')) {
            $avatarFile = $request->file('avatar');
            if ($avatarFile instanceof UploadedFile) {
                $avatarPath = $mediaStorage->storeUploadedFile($avatarFile, 'avatars');

                if ($user->avatar) {
                    $mediaStorage->delete($user->avatar);
                }

                $user->avatar = $avatarPath;
            }
        }

        $user->name = $validated['name'];
        $user->phone = $validated['phone'];
        $user->save();

        return back()
            ->with('dashboard_tab', 'ho-so')
            ->with('status', __('Profile information updated.'));
    }

    public function destroyAvatar(Request $request, MediaStorageService $mediaStorage): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->avatar) {
            $mediaStorage->delete($user->avatar);
            $user->avatar = null;
            $user->save();
        }

        return back()
            ->with('dashboard_tab', 'ho-so')
            ->with('status', __('Profile photo removed.'));
    }

    public function storeAddress(Request $request): RedirectResponse
    {
        $request->session()->flash('dashboard_tab', 'so-dia-chi');

        /** @var User $user */
        $user = $request->user();

        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);

        $validated = $request->validateWithBag('address', [
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', ...$this->phoneRules()],
            'province' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'ward' => ['required', 'string', 'max:100'],
            'street' => ['required', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ], [
            'phone.regex' => __('The phone number must have 10 digits and start with 03, 05, 07, 08 or 09.'),
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $hasAny = $user->addresses()->exists();
            $makeDefault = ! $hasAny || (bool) ($validated['is_default'] ?? false);

            if ($makeDefault) {
                $user->addresses()->update(['is_default' => false]);
            }

            $user->addresses()->create([
                'recipient_name' => $validated['recipient_name'],
                'phone' => $validated['phone'],
                'province' => $validated['province'],
                'district' => $validated['district'] ?? null,
                'ward' => $validated['ward'],
                'street' => $validated['street'],
                'is_default' => $makeDefault,
            ]);
        });

        return back()
            ->with('dashboard_tab', 'so-dia-chi')
            ->with('status', __('New address added.'));
    }

    public function updateAddress(Request $request, Address $address): RedirectResponse
    {
        abort_unless((int) $address->user_id === (int) $request->user()->id, 403);

        $request->session()->flash('dashboard_tab', 'so-dia-chi');
        $request->session()->flash('dashboard_editing_address', $address->id);

        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);

        $validated = $request->validateWithBag('addressEdit', [
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', ...$this->phoneRules()],
            'province' => ['required', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'ward' => ['required', 'string', 'max:100'],
            'street' => ['required', 'string', 'max:255'],
        ], [
            'phone.regex' => __('The phone number must have 10 digits and start with 03, 05, 07, 08 or 09.'),
        ]);

        $address->update([
            'recipient_name' => $validated['recipient_name'],
            'phone' => $validated['phone'],
            'province' => $validated['province'],
            'district' => filled($validated['district'] ?? null) ? $validated['district'] : null,
            'ward' => $validated['ward'],
            'street' => $validated['street'],
        ]);

        return back()
            ->with('dashboard_tab', 'so-dia-chi')
            ->with('status', __('Address updated.'));
    }

    public function setDefaultAddress(Request $request, Address $address): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((int) $address->user_id === (int) $user->id, 403);

        DB::transaction(function () use ($user, $address): void {
            $user->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return back()
            ->with('dashboard_tab', 'so-dia-chi')
            ->with('status', __('Default address updated.'));
    }

    public function destroyAddress(Request $request, Address $address): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless((int) $address->user_id === (int) $user->id, 403);

        DB::transaction(function () use ($user, $address): void {
            $wasDefault = (bool) $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $next = $user->addresses()->latest('id')->first();
                if ($next) {
                    $next->update(['is_default' => true]);
                }
            }
        });

        return back()
            ->with('dashboard_tab', 'so-dia-chi')
            ->with('status', __('Address deleted.'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $request->session()->flash('dashboard_tab', 'bao-mat');

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update([
            'password' => $validated['password'],
        ]);

        app(LogoutOtherSessions::class)->handle($request->user());

        return back()
            ->with('dashboard_tab', 'bao-mat')
            ->with('status', __('Password changed. You have been signed out on other devices.'));
    }

    public function showOrder(Request $request, Order $order): View
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 404);

        $order->load(['items.book']);

        return view('orders.show', [
            'order' => $order,
        ]);
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $request->session()->flash('dashboard_tab', 'bao-mat');

        /** @var User $user */
        $user = $request->user();

        $request->validateWithBag('accountDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $avatar = $user->avatar;

        $deleted = DB::transaction(function () use ($user): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->orders()->exists()) {
                return false;
            }

            return (bool) $locked->delete();
        });

        if (! $deleted) {
            return back()->withErrors(
                ['password' => __('This account could not be deleted. Accounts with existing orders must be retained.')],
                'accountDeletion',
            );
        }

        if ($avatar) {
            Storage::disk('public')->delete($avatar);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
