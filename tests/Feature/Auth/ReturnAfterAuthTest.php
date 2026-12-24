<?php

use App\Models\Item;
use App\Models\User;
use App\Services\BusinessCentralService;
use App\Services\SmsService;
use Illuminate\Support\Str;

const LISTING_URL = '/hand-tools/drills?page=6&brand=bosch';

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create(['email' => 'test@example.com', 'password' => bcrypt('password')]);
    $this->item = Item::create([
        'no' => Str::random(10),
        'category_code' => 'test-category',
        'name' => 'Test Item',
        'slug' => 'test-item',
        'inventory' => 100,
        'unit_price' => 110,
    ]);
});

function openFrom(string $page, string $url)
{
    $version = test()->get(route('about-us'), ['X-Inertia' => 'true'])->headers->get('X-Inertia-Version') ?? '';

    return test()->followingRedirects()->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'referer' => url($page),
    ]);
}

function logIn(array $guestCart = [])
{
    return test()->post(route('login.post'), [
        'login' => 'test@example.com',
        'password' => 'password',
        'guest_cart' => $guestCart,
    ]);
}

function registerAccount(array $guestCart = [])
{
    test()->mock(SmsService::class, function ($mock) {
        $mock->shouldReceive('generateOtp')->andReturn('123456');
        $mock->shouldReceive('sendOtp')->andReturn(['success' => true, 'message' => 'sent']);
    });
    test()->mock(BusinessCentralService::class, fn ($mock) => $mock->shouldReceive('getCustomer')
        ->andReturn(['value' => [['No' => 'C100']]]));

    test()->post(route('register'), [
        'user_type' => 'individual',
        'tax_id' => '12345678901',
        'name' => 'Test',
        'lastname' => 'User',
        'phone_country' => 'GE',
        'phone' => '555123456',
        'email' => 'new@example.com',
        'address' => 'Tbilisi, Rustaveli 1',
        'password' => 'password',
        'password_confirmation' => 'password',
        'captcha_token' => 'test-token',
    ])->assertSessionHasNoErrors();

    return test()->post(route('register.verify-code'), ['otp' => '123456', 'guest_cart' => $guestCart]);
}

it('continues to checkout with the product after buy now and login', function () {
    $checkoutUrl = route('checkout.index', ['item_ids' => [$this->item->id]]);
    openFrom(LISTING_URL, $checkoutUrl)->assertOk();

    $response = logIn([['id' => $this->item->id, 'quantity' => 3, 'uom' => null]]);

    expect(urldecode($response->headers->get('Location')))->toBe(urldecode($checkoutUrl));
    $this->get($response->headers->get('Location'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Checkout/Index')->where('cartItems.0.quantity', 3));
});

it('continues to checkout with the product after buy now and registration', function () {
    $checkoutUrl = route('checkout.index', ['item_ids' => [$this->item->id]]);
    openFrom(LISTING_URL, $checkoutUrl)->assertOk();
    openFrom('/login', route('register.show'))->assertOk();

    $response = registerAccount([['id' => $this->item->id, 'quantity' => 2, 'uom' => null]]);

    expect(urldecode($response->headers->get('Location')))->toBe(urldecode($checkoutUrl));
    $this->get($response->headers->get('Location'))
        ->assertInertia(fn ($page) => $page->component('Checkout/Index')->where('cartItems.0.quantity', 2));
});

it('returns to the latest listing page after login', function () {
    openFrom('/', route('login'));
    openFrom(LISTING_URL, route('login'));

    logIn()->assertRedirect(url(LISTING_URL));
});

it('returns to the listing page after registration', function () {
    openFrom(LISTING_URL, route('login'));
    openFrom('/login', route('register.show'));

    registerAccount()->assertRedirect(url(LISTING_URL));
});

it('returns to the listing page in another language', function () {
    $site = rtrim(config('app.url'), '/').'/en';

    openFrom($site.LISTING_URL, $site.'/login')->assertOk();
    openFrom($site.'/login', $site.'/register')->assertOk();

    expect(logIn()->headers->get('Location'))->toBe($site.LISTING_URL);
});

it('opens the cart with the guest items after login', function () {
    openFrom(LISTING_URL, route('cart.index'));

    logIn([['id' => $this->item->id, 'quantity' => 2, 'uom' => null]])->assertRedirect(route('cart.index'));

    $this->get(route('cart.index'))
        ->assertInertia(fn ($page) => $page->component('Cart/Index')->has('cartItems', 1));
});

it('keeps the destination when the login page is refreshed', function () {
    openFrom(LISTING_URL, route('cart.index'));
    $this->get(route('login'), ['referer' => url(LISTING_URL)]);

    logIn()->assertRedirect(route('cart.index'));
});

it('never returns to another site', function () {
    $this->get(route('login'), ['referer' => 'https://evil.example/page']);

    logIn()->assertRedirect(route('home'));
});

it('keeps the account quantity and skips deleted products', function () {
    $this->user->carts()->create(['item_id' => $this->item->id, 'quantity' => 5]);

    logIn([
        ['id' => $this->item->id, 'quantity' => 2, 'uom' => null],
        ['id' => (string) Str::uuid(), 'quantity' => 1],
    ])->assertSessionHasNoErrors();

    expect($this->user->carts()->pluck('quantity')->all())->toBe([5]);
});
