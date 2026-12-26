<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BillPaymentController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ProductController;
use App\Models\Bill;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
|
|    Method	   |  URI	                        | Action       | Route Name
|    ----------|--------------------------------|--------------|--------------------
|    GET	   |  /photos	                    | index        | photos.index
|    GET	   |  /photos/create	            | create       | photos.create
|    POST	   |  /photos	                    | store        | photos.store
|    GET	   |  /photos/{photo}               | show         | photos.show
|    GET	   |  /photos/{photo}/edit          | edit         | photos.edit
|    PUT/PATCH |  /photos/{photo}               | update       | photos.update
|    DELETE	   |  /photos/{photo}               | destroy      | photos.destroy
|    POST	   |  /photos/{photo}/restore       | restore      | photos.restore
|    DELETE	   |  /photos/{photo}/force-destroy | forceDestroy | photos.forceDestroy
*/

Route::middleware(['auth', 'verified', 'role:Owner'])->group(function () {

    Route::get('/business', [BusinessController::class, 'edit'])
        ->name('business.edit');
    Route::patch('/business/{business}', [BusinessController::class, 'update'])
        ->name('business.update');
    Route::delete('/business/{business}', [BusinessController::class, 'destroy'])
        ->name('business.destroy');

    // Route::Resource('account', UserController::class)->only(['store', 'update', 'destroy', 'forceDestroy', 'restore']);
    Route::post('/account', [UserController::class, 'store'])->name('account.store');
    Route::patch('/account/{account}', [UserController::class, 'update'])->name('account.update');
    Route::delete('/account/{account}', [UserController::class, 'destroy'])->name('account.destroy');
    Route::post('/account/{id}/restore', [UserController::class, 'restore'])->name('account.restore');
    Route::delete('/account/{id}/force-destroy', [UserController::class, 'forceDestroy'])->name('account.forceDestroy');
});

// Paddle subscription routes. `payments` is first, so they return 404 for
// everyone when PAYMENTS_ENABLED is false.
Route::middleware(['payments', 'auth', 'verified', 'role:Owner'])->group(function () {
    Route::get('/update-payment-method', [SubscriptionController::class, 'updatePaymentMethod'])->name('subscription.updatePaymentMethod');
    Route::get('/subscription/swap-to-advanced/{period}', [SubscriptionController::class, 'swapToAdvanced'])->name('subscription.swapToAdvanced');
    Route::get('/subscription/swap-to-enhanced/{period}', [SubscriptionController::class, 'swapToEnhanced'])->name('subscription.swapToEnhanced');
    Route::get('/subscription/swap-to-basic/{period}', [SubscriptionController::class, 'swapToBasic'])->name('subscription.swapToBasic');
    Route::get('/subscription/pause', [SubscriptionController::class, 'pause'])->name('subscription.pause');
    Route::get('/subscription/pause-now', [SubscriptionController::class, 'pauseNow'])->name('subscription.pauseNow');
    Route::get('/subscription/resume', [SubscriptionController::class, 'resume'])->name('subscription.resume');
});

Route::middleware(['auth', 'verified', 'subscribed'])->group(function () {
    Route::post('/inventory', [ProductController::class, 'store'])->name('product.store');
    Route::patch('/inventory/{product}', [ProductController::class, 'update'])->name('product.update');
    Route::delete('/inventory/{product}', [ProductController::class, 'destroy'])->name('product.destroy');
    Route::Resource('bill', BillController::class)->only(['store', 'create', 'edit']);
    Route::patch('/bill/{bill}', [BillController::class, 'update'])->name('bill.update')
        ->missing(fn () => BillPaymentController::billIsGone());
    // A bill that is already deleted (a second window, a double click): show the list again, no error page.
    Route::delete('/bill/{bill}', [BillController::class, 'destroy'])->name('bill.destroy')
        ->missing(fn () => redirect()->back(303));
    // Before /bill/{bill}/payment.
    Route::post('/bill/customers/payment', [BillPaymentController::class, 'storeForCustomer'])->name('bill.customers.payment.store');
    Route::post('/bill/{bill}/payment', [BillPaymentController::class, 'store'])->name('bill.payment.store')
        ->missing(fn () => BillPaymentController::billIsGone());
    // A payment that is already removed: show the page again.
    Route::delete('/bill/{bill}/payment/{payment}', [BillPaymentController::class, 'destroy'])->name('bill.payment.destroy')
        ->scopeBindings()
        ->missing(fn (Request $request) => $request->route('bill') instanceof Bill
            ? redirect()->back(303) : BillPaymentController::billIsGone());
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/bill', [BillController::class, 'index'])->name('bill.index');
    Route::post('/bill/search', [BillController::class, 'search'])->name('bill.search');
    Route::get('/bill/customers', [BillController::class, 'customers'])->name('bill.customers');
    Route::get('/inventory', [ProductController::class, 'index'])->name('product.index'); //notice the endpoint `/inventory` can easily change but the real deal url is `product.index` that will be used in frontend.
    Route::get('/inventory/{product}', [ProductController::class, 'show'])->name('product.show');
    Route::get('/inventory/barcode/{barcode}', [ProductController::class, 'barcode'])->name('product.barcode');


    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

Route::middleware(['payments', 'auth', 'role:Owner', 'unsubscribed'])->group(function () {
    Route::get('/subscribe', [SubscriptionController::class, 'subscribe'])->name('subscription.subscribe');
    Route::get('/subscription/plans', [SubscriptionController::class, 'plans'])->name('subscription.plans');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [UserController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [UserController::class, 'update'])->name('profile.update');
});

Route::middleware(['guest'])->group(function () {
    // The home page has one URL for each language: / (English) and /ar
    // (Arabic; SetLocale sets the language from the path). Search engines send
    // no cookie and no Accept-Language, so only a separate URL lets them index
    // the Arabic page. / still follows the cookie and Accept-Language of the
    // visitor, with no redirect. The hreflang links of app.blade.php connect
    // the two URLs.
    $home = function () {
        return Inertia::render('Guest/Welcome/index', [
            'plansMaxRes' => config('constants.planResources'),
            'betaMaxRes' => config('constants.betaResources'),
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            //'laravelVersion' => Application::VERSION,//10.25.2
            //'phpVersion' => PHP_VERSION,//8.1.10
        ])->withViewData(['meta' => [
            // The same words as the <Head title> and the hero text of the page.
            'title' => __('Point of Sale App'),
            'description' => __('Point of sale for small shops. Inventory, barcode checkout, receipts, and a sales dashboard. In English and Arabic.'),
            // The same URLs as the canonical links of the two pages.
            'alternates' => [
                'en' => url('/') . '/',
                'ar' => route('home.ar'),
                'x-default' => url('/') . '/',
            ],
        ]]);
    };
    Route::get('/', $home);
    Route::get('/ar', $home)->name('home.ar');
});

//Anyone
Route::get('/bill/{bill}', [BillController::class, 'show'])->name('bill.show');

//if you changed privacy & terms url you have to redirect the old url; it used on third party such as X(twitter).
Route::get('/privacy-policy', function () {
    return Inertia::render('Anyone/PrivacyPolicy')->withViewData(['meta' => [
        'title' => __('Privacy Policy'),
        'description' => __('CornerTill Privacy Policy. Supplement to the KafLabs Privacy Policy.'),
    ]]);
})->name('privacyPolicy');
//if you changed privacy & terms url you have to redirect the old url; it is used on third party such as X(twitter).
Route::get('/terms-and-conditions', function () {
    return Inertia::render('Anyone/TermsAndConditions')->withViewData(['meta' => [
        'title' => __('Terms'),
        'description' => __('CornerTill Terms. Supplement to the KafLabs Terms of Service.'),
    ]]);
})->name('termsAndConditions');

// The public pages for search engines. public/robots.txt points to this URL.
// The home page has an Arabic URL; on the other pages the language comes from
// a cookie, so each of them has only one URL.
Route::get('/sitemap.xml', function () {
    $urls = [url('/'), route('home.ar'), route('privacyPolicy'), route('termsAndConditions')];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as $loc) {
        $xml .= '  <url><loc>'.e($loc).'</loc></url>'."\n";
    }
    $xml .= '</urlset>'."\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');





require __DIR__ . '/auth.php';
