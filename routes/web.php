<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\BuilderController;
use App\Http\Controllers\Admin\MaterialPagesController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Candidacy\CandidacyController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormFileController;
use App\Http\Controllers\GlueUpController;
use App\Http\Controllers\GroupLeaderController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\LearnController;
use App\Http\Controllers\MaterialViewController;
use App\Http\Controllers\MiscController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProgrammeSessionController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StoredFileController;
use Illuminate\Support\Facades\Route;

// ── Public ─────────────────────────────────────────────
Route::get('/', [PageController::class, 'home'])->name('home');

Route::get('/programmes', [CourseController::class, 'index'])->name('catalogue');
Route::get('/programmes/category/{category:slug}', [CourseController::class, 'index'])->name('catalogue.category');
Route::get('/courses/{course:slug}', [CourseController::class, 'show'])->name('courses.show');

Route::get('/insights', [InsightController::class, 'index'])->name('insights.index');
Route::get('/insights/category/{term:slug}', [InsightController::class, 'index'])->name('insights.category');
Route::get('/insights/{post:slug}', [InsightController::class, 'show'])->name('insights.show');

Route::get('/search', [SearchController::class, 'index'])->name('search');
Route::get('/search.json', [SearchController::class, 'json'])->middleware('throttle:60,1,get-search-json:')->name('search.json');

Route::get('/verify', [CertificateController::class, 'lookup'])->name('certificates.lookup');
Route::get('/verify/{number}', [CertificateController::class, 'verify'])->name('certificates.verify');

Route::get('/forms/{form:slug}', [FormController::class, 'show'])->name('forms.show');
Route::post('/forms/{form:slug}', [FormController::class, 'submit'])->middleware('throttle:10,1,post-forms:')->name('forms.submit');

Route::get('/events', [GlueUpController::class, 'events'])->name('events.index');
Route::get('/events/{event:event_id}/register', [GlueUpController::class, 'registerForEvent'])->middleware('throttle:30,1,get-events-register:')->name('events.register');
Route::get('/membership/renew', [GlueUpController::class, 'renew'])->middleware('throttle:30,1,get-membership-renew:')->name('membership.renew');

Route::get('/sessions/{session}/calendar.ics', [MiscController::class, 'sessionIcs'])->name('sessions.ics');
Route::get('/programmes/{course:slug}/presenters', [ProgrammeSessionController::class, 'presenters'])->name('programmes.presenters');
Route::get('/presenters/{presenter}/photo', [ProgrammeSessionController::class, 'photo'])->name('presenters.photo');
Route::middleware('auth')->group(function () {
    Route::post('/sessions/{session}/register', [ProgrammeSessionController::class, 'register'])->middleware('throttle:30,1')->name('sessions.register');
    Route::delete('/sessions/{session}/register', [ProgrammeSessionController::class, 'unregister'])->name('sessions.unregister');
    Route::get('/admin/presenters/{presenter}/letter.pdf', [ProgrammeSessionController::class, 'letter'])->middleware('role:admin|editor')->name('presenters.letter');
});
Route::get('/calendar/{token}.ics', [MiscController::class, 'calendarFeed'])->name('calendar.feed');

Route::get('/manifest.webmanifest', [MiscController::class, 'manifest'])->name('pwa.manifest');
Route::get('/offline', [MiscController::class, 'offline'])->name('offline');
Route::get('/sitemap.xml', [MiscController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [MiscController::class, 'robots']);

// ── Cart & checkout (guest checkout creates an account) ──
Route::get('/cart', [CartController::class, 'show'])->name('cart');
Route::post('/cart/add/{product}', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/course/{course:slug}', [CartController::class, 'addCourse'])->name('cart.add-course');
Route::patch('/cart/items/{item}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/items/{item}', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/coupon', [CartController::class, 'coupon'])->name('cart.coupon');
Route::delete('/cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');

Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'place'])->middleware('throttle:10,1,post-checkout:')->name('checkout.place');
Route::get('/checkout/pay/{order:number}', [CheckoutController::class, 'pay'])->name('checkout.pay');
Route::get('/checkout/return', [CheckoutController::class, 'return'])->name('checkout.return');
Route::get('/checkout/cancel', [CheckoutController::class, 'cancel'])->name('checkout.cancel');
Route::post('/payments/{gateway}/notify', [CheckoutController::class, 'notify'])->name('payments.notify');

// ── Auth ───────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:8,1,post-login:');
    Route::get('/login/glue-up', [GlueUpController::class, 'showSignIn'])->name('glueup.login');
    Route::post('/login/glue-up', [GlueUpController::class, 'signIn'])->middleware('throttle:6,1,post-login-glue-up:');
    Route::get('/register', [RegistrationController::class, 'showRegister'])->name('register');
    Route::post('/register', [RegistrationController::class, 'register'])->middleware('throttle:20,1,post-register:');
    Route::post('/register/check', [RegistrationController::class, 'check'])->middleware('throttle:20,1,post-register-check:')->name('register.check');
    Route::get('/register/details', [RegistrationController::class, 'details'])->name('register.details');
    Route::get('/register/found', [RegistrationController::class, 'found'])->name('register.found');
    Route::post('/register/found', [RegistrationController::class, 'sendLink'])->middleware('throttle:5,1,post-register-found:');
    Route::get('/forgot-password', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendReset'])->middleware('throttle:5,1,post-forgot-password:')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update');
});
Route::get('/register/claim/{token}', [RegistrationController::class, 'showClaim'])->middleware('throttle:20,1,get-register-claim:')->name('register.claim');
Route::post('/register/claim/{token}', [RegistrationController::class, 'claim'])->middleware('throttle:10,1,post-register-claim:');
Route::get('/companies/search', [RegistrationController::class, 'companies'])->middleware('throttle:40,1,get-companies-search:')->name('companies.search');
Route::middleware(['signed', 'throttle:20,1,post-signed-links:'])->group(function () {
    Route::get('/company-requests/{member}', [CompanyController::class, 'showRequest'])->name('company.requests.show');
    Route::post('/company-requests/{member}', [CompanyController::class, 'decideRequest']);
    Route::get('/email-preferences', [AccessController::class, 'preferences'])->name('email-preferences');
    Route::post('/email-preferences', [AccessController::class, 'savePreferences']);
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/session/refresh', SessionController::class)->middleware('throttle:60,1,get-session-refresh:')->name('session.refresh');
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [AuthController::class, 'verifyNotice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verify'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1,post-email-verification-notification:')->name('verification.send');
});

// ── Learning (content access is checked inside the controller: open courses need no login) ──
Route::get('/courses/{course:slug}/lessons/{lesson:slug}', [LearnController::class, 'lesson'])->name('lessons.show');
Route::get('/courses/{course:slug}/lessons/{lesson:slug}/topics/{topic:slug}', [LearnController::class, 'topic'])->name('topics.show');
Route::get('/courses/{course:slug}/quizzes/{quiz}', [LearnController::class, 'quiz'])->name('quizzes.show');
Route::get('/materials/{type}/{id}/{index}', [LearnController::class, 'material'])->middleware('signed')->name('materials.download');
Route::middleware('signed')->whereIn('type', ['lesson', 'topic'])->group(function () {
    Route::get('/materials/{type}/{id}/{index}/view', [MaterialViewController::class, 'manifest'])->whereNumber(['id', 'index'])->name('materials.view');
    Route::get('/materials/{type}/{id}/{index}/pages/{page}', [MaterialViewController::class, 'page'])->whereNumber(['id', 'index', 'page'])->name('materials.page');
});

Route::middleware('auth')->group(function () {
    Route::post('/courses/{course:slug}/enrol', [CourseController::class, 'enrol'])->name('courses.enrol');
    Route::post('/courses/{course:slug}/wishlist', [CourseController::class, 'wishlist'])->name('courses.wishlist');
    Route::post('/courses/{course:slug}/reviews', [CourseController::class, 'review'])->name('courses.review');
    Route::get('/courses/{course:slug}/resume', [LearnController::class, 'resume'])->name('courses.resume');
    Route::post('/learn/video-progress', [LearnController::class, 'videoProgress'])->middleware('throttle:120,1,post-learn-video-progress:')->name('learn.video');
    Route::post('/lessons/{lesson}/assignment', [LearnController::class, 'uploadAssignment'])->name('assignments.upload');
    Route::get('/assignments/{assignment}/file', [LearnController::class, 'assignmentFile'])->name('assignments.file');
    Route::post('/protection/log', [MiscController::class, 'protectionLog'])->middleware('throttle:30,1,post-protection-log:')->name('protection.log');

    Route::get('/my-learning', [AccountController::class, 'dashboard'])->name('my-learning');
    Route::get('/my-learning/certificates', [AccountController::class, 'certificates'])->name('my-learning.certificates');
    Route::get('/my-learning/cpd', [AccountController::class, 'cpd'])->name('my-learning.cpd');
    Route::get('/my-learning/cpd/record.pdf', [AccountController::class, 'cpdPdf'])->name('my-learning.cpd-pdf');
    Route::get('/my-learning/orders', [AccountController::class, 'orders'])->name('my-learning.orders');
    Route::get('/my-learning/orders/{order:number}', [AccountController::class, 'order'])->name('my-learning.order');
    Route::get('/my-learning/orders/{order:number}/invoice', [AccountController::class, 'invoice'])->name('orders.invoice');
    Route::get('/my-learning/notes', [AccountController::class, 'notes'])->name('my-learning.notes');
    Route::get('/my-learning/saved', [AccountController::class, 'saved'])->name('my-learning.saved');
    Route::get('/my-learning/achievements', [AccountController::class, 'achievements'])->name('my-learning.achievements');
    Route::get('/certificates/{certificate:number}/download', [CertificateController::class, 'download'])->name('certificates.download');

    Route::get('/account/profile', [AccountController::class, 'profile'])->name('account.profile');
    Route::put('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
    Route::get('/account/id-number', [AccountController::class, 'idNumber'])->middleware('throttle:20,1,get-account-id-number:')->name('account.id-number');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::get('/account/privacy', [AccountController::class, 'privacy'])->name('account.privacy');
    Route::get('/account/privacy/export', [AccountController::class, 'exportData'])->name('account.export');
    Route::delete('/account', [AccountController::class, 'destroy'])->name('account.destroy');

    Route::get('/gift/{code}', [CheckoutController::class, 'redeemGift'])->name('gift.redeem');

    Route::get('/my-learning/access', [AccessController::class, 'index'])->name('my-learning.access');
    Route::post('/courses/{course:slug}/start', [AccessController::class, 'start'])->name('courses.start');

    Route::prefix('my-learning/company')->name('company.')->group(function () {
        Route::get('/', [CompanyController::class, 'index'])->name('index');
        Route::post('/', [CompanyController::class, 'store'])->middleware('throttle:10,1,post-company-open:')->name('store');
        Route::post('/join', [CompanyController::class, 'join'])->middleware('throttle:10,1,post-join:')->name('join');
        Route::post('/membership/{member}', [CompanyController::class, 'respond'])->name('respond');
        Route::post('/{company}/staff', [CompanyController::class, 'addStaff'])->middleware('throttle:10,1,post-staff:')->name('staff.add');
        Route::post('/{company}/staff/{member}', [CompanyController::class, 'updateStaff'])->name('staff.update');
        Route::post('/{company}/tokens', [CompanyController::class, 'assign'])->name('tokens.assign');
        Route::delete('/{company}/tokens/{grant}', [CompanyController::class, 'takeBack'])->name('tokens.take-back');
        Route::post('/{company}/quote', [CompanyController::class, 'quote'])->middleware('throttle:5,1,post-quote:')->name('quote');
        Route::get('/{company}/export', [CompanyController::class, 'export'])->name('export');
    });

    // Structured Candidacy Programme: the candidate's own case, and the workspace of mentors and workplace supervisors
    Route::get('/my-learning/candidacy', [CandidacyController::class, 'show'])->name('candidacy.show');
    Route::get('/my-learning/candidacy/pack', [CandidacyController::class, 'pack'])->middleware('throttle:10,1,get-candidacy-pack:')->name('candidacy.pack');
    Route::get('/candidacy/workspace', [CandidacyController::class, 'workspace'])->name('candidacy.workspace');
    Route::get('/candidacy/workspace/{candidate:reference}', [CandidacyController::class, 'case'])->name('candidacy.case');
    Route::get('/candidacy/files/{type}/{id}/{file}', [CandidacyController::class, 'file'])->whereIn('type', ['evidence', 'council'])->whereNumber('id')->name('candidacy.file');
    Route::get('/candidacy/cases/{candidate:reference}/pack', [CandidacyController::class, 'casePack'])->middleware('throttle:10,1,get-candidacy-pack:')->name('candidacy.case-pack');
    Route::get('/form-files/{submission}/{file}', [FormFileController::class, 'show'])->name('form-files.show');

    Route::get('/my-learning/team', [GroupLeaderController::class, 'index'])->name('team.index');
    Route::get('/my-learning/team/{group}', [GroupLeaderController::class, 'show'])->name('team.show');
    Route::post('/my-learning/team/{group}/members', [GroupLeaderController::class, 'addMember'])->name('team.members.add');
    Route::delete('/my-learning/team/{group}/members/{user}', [GroupLeaderController::class, 'removeMember'])->name('team.members.remove');
    Route::get('/my-learning/team/{group}/export', [GroupLeaderController::class, 'export'])->name('team.export');

    Route::post('/impersonate/stop', [MiscController::class, 'stopImpersonating'])->name('impersonate.stop');
});
Route::get('/admin/impersonate/{user}', [MiscController::class, 'impersonate'])->middleware(['auth', 'role:admin'])->name('impersonate.start');

// ── Files at Bunny ──
// Addresses in older pages start with /storage. When the file is no longer on the hosting, it is at Bunny.
Route::get('/storage/{path}', [StoredFileController::class, 'public'])->where('path', '.*')->name('stored.public');
Route::get('/admin/files/{path}', [StoredFileController::class, 'admin'])->where('path', '.*')->middleware(['auth', 'role:admin|editor|facilitator'])->name('admin.file');
Route::post('/admin/videos/upload', [StoredFileController::class, 'startVideo'])->middleware(['auth', 'role:admin|editor|facilitator', 'throttle:60,1'])->name('admin.videos.upload');

// ── Preparing "view online only" materials (staff browser → page images) ──
Route::prefix('admin/material-pages')->middleware(['auth', 'role:admin|editor|facilitator'])->name('material-pages.')->group(function () {
    Route::post('/next', [MaterialPagesController::class, 'next'])->name('next');
    Route::get('/{key}/source', [MaterialPagesController::class, 'source'])->name('source');
    Route::post('/{key}/pages/{page}', [MaterialPagesController::class, 'store'])->whereNumber('page')->name('store');
    Route::post('/{key}/finish', [MaterialPagesController::class, 'finish'])->name('finish');
    Route::post('/{key}/fail', [MaterialPagesController::class, 'fail'])->name('fail');
});

// ── Visual page builder (GrapesJS) ────────────────────────
Route::prefix('admin/builder')->middleware(['auth', 'role:admin|editor'])->name('builder.')->group(function () {
    Route::get('/dynamic-preview', [BuilderController::class, 'dynamic'])->name('dynamic');
    Route::post('/upload', [BuilderController::class, 'upload'])->name('upload');
    Route::get('/{type}/{id}', [BuilderController::class, 'edit'])->whereIn('type', ['page', 'template', 'block'])->whereNumber('id')->name('edit');
    Route::post('/{type}/{id}', [BuilderController::class, 'save'])->whereIn('type', ['page', 'template', 'block'])->whereNumber('id')->name('save');
    Route::post('/{type}/{id}/restore/{revision}', [BuilderController::class, 'restore'])->name('restore');
});

// Named alias used by menus and the header CTA
Route::get('/contact-us', [PageController::class, 'contact'])->name('contact');

// ── Builder pages: catch-all (must stay last) ─────────────
Route::get('/{path}', [PageController::class, 'show'])->where('path', '^(?!admin|livewire|storage|private-files|build|api).*$')->name('pages.show');
