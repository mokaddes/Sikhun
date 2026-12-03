<?php

use App\Http\Controllers\Public\BlogController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\ReferralController as PublicReferralController;
use App\Http\Controllers\Student\AccessController;
use App\Http\Controllers\Student\AiChatController;
use App\Http\Controllers\Student\Auth\EmailVerificationController;
use App\Http\Controllers\Student\Auth\OtpAuthController;
use App\Http\Controllers\Student\Auth\PasswordResetController;
use App\Http\Controllers\Student\Auth\SocialAuthController;
use App\Http\Controllers\Student\Auth\StudentAuthController;
use App\Http\Controllers\Student\BookshelfController;
use App\Http\Controllers\Student\CourseController;
use App\Http\Controllers\Student\DashboardController;
use App\Http\Controllers\Student\FeedbackController as StudentFeedbackController;
use App\Http\Controllers\Student\EssayController;
use App\Http\Controllers\Student\ExamController;
use App\Http\Controllers\Student\FlashcardController;
use App\Http\Controllers\Student\LeaderboardController;
use App\Http\Controllers\Student\LibraryController;
use App\Http\Controllers\Student\MyBookController;
use App\Http\Controllers\Student\MyBookReaderController;
use App\Http\Controllers\Student\OnboardingController;
use App\Http\Controllers\Student\NotificationController;
use App\Http\Controllers\Student\ProfileController;
use App\Http\Controllers\Student\QuestionBankPracticeController;
use App\Http\Controllers\Student\ReaderController;
use App\Http\Controllers\Student\ReferralController;
use App\Http\Controllers\Student\ScheduleController;
use App\Http\Controllers\Student\SubscriptionController;
use App\Http\Controllers\Student\TicketController as StudentTicketController;
use App\Http\Controllers\Student\WalletController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
*/
Route::get('/sitemap.xml', [\App\Http\Controllers\Public\SitemapController::class, 'index'])->name('sitemap');
Route::get('/llms.txt', [\App\Http\Controllers\Public\LlmsController::class, 'index'])->name('llms');
Route::get('/llms-full.txt', [\App\Http\Controllers\Public\LlmsController::class, 'full'])->name('llms.full');
Route::get('/'.\App\Services\IndexNowService::KEY.'.txt', function () {
    return response(\App\Services\IndexNowService::KEY, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->name('indexnow.key');
Route::get('/firebase-messaging-sw.js', \App\Http\Controllers\FirebaseServiceWorkerController::class)->name('firebase.sw');
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/contact', [\App\Http\Controllers\Public\ContactController::class, 'show'])->name('contact.show');
Route::post('/contact', [\App\Http\Controllers\Public\ContactController::class, 'submit'])
    ->middleware('throttle:contact')
    ->name('contact.submit');
Route::get('/r/{code}', [PublicReferralController::class, 'trackClick'])
    ->where('code', '[A-Za-z0-9-]+')
    ->name('referrals.track');

// Public Blog (accessible without login)
Route::prefix('blog')->name('blog.')->group(function () {
    Route::get('/', [BlogController::class, 'index'])->name('index');
    Route::get('/category/{category:slug}', [BlogController::class, 'category'])->name('category');
    Route::get('/{post:slug}', [BlogController::class, 'show'])->name('show');
});

// Public Library (browse & detail are public; read, buy, and add-to-shelf require auth)
Route::get('/library', [LibraryController::class, 'index'])->name('library.index');
Route::get('/library/{book:slug}', [LibraryController::class, 'show'])->name('library.show');

// Public Job News Portal (accessible without login)
Route::get('/job-news', [\App\Http\Controllers\Public\JobController::class, 'index'])->name('jobs.index');
Route::get('/job-news/{slug}', [\App\Http\Controllers\Public\JobController::class, 'show'])->name('jobs.show');
Route::redirect('/jobs', '/job-news', 301);
Route::get('/jobs/{slug}', function (string $slug) {
    return redirect("/job-news/{$slug}", 301);
});

// Public Programmatic SEO Question Bank (accessible without login)
Route::prefix('questions')->name('public.questions.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Public\PublicQuestionBankController::class, 'hub'])->name('hub');
    Route::get('/subject/{slug}', [\App\Http\Controllers\Public\PublicQuestionBankController::class, 'subject'])->name('subject');
    Route::get('/{slug}', [\App\Http\Controllers\Public\PublicQuestionBankController::class, 'collection'])->name('collection');
});

// Public University Admission Notices Portal (accessible without login)
Route::get('/admission-notice', [\App\Http\Controllers\Public\AdmissionController::class, 'index'])->name('admissions.index');
Route::get('/admission-notice/{slug}', [\App\Http\Controllers\Public\AdmissionController::class, 'show'])->name('admissions.show');

// Public Student Tools Hub & Result Checker (accessible without login)
Route::get('/tools', [\App\Http\Controllers\Public\ToolController::class, 'tools'])->name('tools.index');
Route::get('/tools/bangladesh-map/{layer}/{region?}', [\App\Http\Controllers\Public\ToolController::class, 'bangladeshMap'])
    ->whereIn('layer', \App\Services\BangladeshMapCatalog::VALID_LAYERS)
    ->name('tools.bangladesh-map');
Route::get('/tools/{toolSlug}', [\App\Http\Controllers\Public\ToolController::class, 'tools'])->name('tools.show');
Route::redirect('/calculators', '/tools', 301);
Route::get('/results', [\App\Http\Controllers\Public\ToolController::class, 'results'])->name('tools.results');

// Public Courses (browse, detail, free-preview lessons & guest checkout are public)
Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{course:slug}', [CourseController::class, 'show'])->name('courses.show');
Route::get('/courses/{course:slug}/demo-stream', [CourseController::class, 'streamDemo'])->name('courses.demo.stream');
Route::post('/courses/{course}/guest-enroll', [CourseController::class, 'guestEnroll'])->name('courses.guest-enroll');
Route::get('/courses/{course:slug}/sections/{section}/lessons/{lesson}', [CourseController::class, 'lesson'])->name('courses.lesson');
Route::get('/courses/{course:slug}/sections/{section}/lessons/{lesson}/video', [CourseController::class, 'streamVideo'])->name('courses.lesson.video');
Route::get('/courses/{course:slug}/sections/{section}/lessons/{lesson}/download', [CourseController::class, 'downloadAttachment'])->name('courses.lesson.download');

// Public Subscription Plans (accessible without login)
Route::get('/plans', [SubscriptionController::class, 'plans'])->name('subscription.plans');

Route::get('/p/{page:slug}', [PageController::class, 'show'])->name('pages.show');

Route::post('/language/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['bn', 'en'], true), 404);
    session(['locale' => $locale]);

    return back();
})->name('language.switch');

Route::get('/support/conversation', [\App\Http\Controllers\Public\SupportController::class, 'show'])->name('support.show');
Route::post('/support/message', [\App\Http\Controllers\Public\SupportController::class, 'send'])
    ->middleware('throttle:support-message')
    ->name('support.send');
Route::post('/support/conversation/ticket', [\App\Http\Controllers\Public\SupportController::class, 'handoff'])
    ->middleware('throttle:support-handoff')
    ->name('support.handoff');

/*
|--------------------------------------------------------------------------
| Student guest routes (web guard)
|--------------------------------------------------------------------------
*/
Route::middleware('guest:web')->group(function () {
    Route::get('/register', [StudentAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [StudentAuthController::class, 'register'])->middleware('throttle:register');
    Route::get('/login', [StudentAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [StudentAuthController::class, 'login'])->middleware('throttle:auth');
    Route::post('/otp/send', [OtpAuthController::class, 'send'])->middleware('throttle:auth')->name('otp.send');
    Route::post('/otp/login', [OtpAuthController::class, 'login'])->middleware('throttle:auth')->name('otp.login');
    Route::post('/otp/register', [OtpAuthController::class, 'register'])->middleware('throttle:register')->name('otp.register');
    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('oauth.redirect');
    Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('oauth.callback');

    // Password reset (email link). Always rate-limited so the endpoint
    // cannot be used to spam a student's inbox or enumerate accounts.
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:auth')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:auth')->name('password.store');
});

/*
|--------------------------------------------------------------------------
| Email verification (web guard)
|--------------------------------------------------------------------------
| Deliberately outside the student.active group: a deactivated account must
| still be able to verify, and the signed link may land after a logout.
*/
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

Route::middleware('auth:web')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});

/*
|--------------------------------------------------------------------------
| Student authenticated routes (web guard)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:web', 'student.active'])->group(function () {
    Route::post('/logout', [StudentAuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding/step', [OnboardingController::class, 'saveStep'])->name('onboarding.step');
    Route::post('/onboarding/skip', [OnboardingController::class, 'skip'])->name('onboarding.skip');

    // Library actions (read, purchase, chapter purchase, add to shelf MUST require auth)
    Route::post('/library/{book}/purchase', [LibraryController::class, 'purchase'])->name('library.purchase');
    Route::post('/library/{book}/chapters/purchase', [LibraryController::class, 'purchaseChapters'])->name('library.chapters.purchase-multiple');
    Route::post('/library/{book}/chapters/{chapter}/purchase', [LibraryController::class, 'purchaseChapter'])->name('library.chapters.purchase');
    Route::post('/library/{book}/shelf', [LibraryController::class, 'addToShelf'])->name('library.shelf-add');

    // Bookshelf
    Route::get('/bookshelf', [BookshelfController::class, 'index'])->name('bookshelf.index');

    // My Books — student's own uploaded PDFs
    Route::post('/my-books', [MyBookController::class, 'store'])->name('my-books.store');
    Route::delete('/my-books/{myBook}', [MyBookController::class, 'destroy'])->name('my-books.destroy');

    // Authenticated Course enrollment & lesson completion
    Route::post('/courses/{course}/enroll', [CourseController::class, 'enroll'])->name('courses.enroll');
    Route::post('/courses/{course}/sections/{section}/lessons/{lesson}/complete', [CourseController::class, 'completeLesson'])->name('courses.lesson.complete');

    // Reader (catalog books)
    Route::get('/library/{book}/read', [ReaderController::class, 'show'])->name('reader.show');
    Route::get('/library/{book}/read/page/{page}/url', [ReaderController::class, 'pageUrl'])->name('reader.page-url');
    Route::post('/library/{book}/read/progress', [ReaderController::class, 'saveProgress'])->name('reader.progress');
    Route::post('/library/{book}/read/chat', [ReaderController::class, 'chat'])->middleware('throttle:ai')->name('reader.chat');

    // My Book reader (own uploads)
    Route::get('/my-books/{myBook}/read', [MyBookReaderController::class, 'show'])->name('my-books.reader.show');
    Route::get('/my-books/{myBook}/read/page/{page}/url', [MyBookReaderController::class, 'pageUrl'])->name('my-books.reader.page-url');
    Route::post('/my-books/{myBook}/read/progress', [MyBookReaderController::class, 'saveProgress'])->name('my-books.reader.progress');
    Route::post('/my-books/{myBook}/read/chat', [MyBookReaderController::class, 'chat'])->middleware('throttle:ai')->name('my-books.reader.chat');

    // Wallet
    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::post('/wallet/recharge', [WalletController::class, 'recharge'])->name('wallet.recharge');
    Route::post('/wallet/orders/{order}/verify', [WalletController::class, 'verifyOrder'])->name('wallet.orders.verify');

    // Support tickets and feedback
    Route::get('/support/tickets', [StudentTicketController::class, 'index'])->name('support.tickets.index');
    Route::post('/support/tickets', [StudentTicketController::class, 'store'])->name('support.tickets.store');
    Route::get('/support/tickets/{ticket}', [StudentTicketController::class, 'show'])->name('support.tickets.show');
    Route::post('/support/tickets/{ticket}/messages', [StudentTicketController::class, 'reply'])->name('support.tickets.reply');
    Route::get('/feedback', [StudentFeedbackController::class, 'index'])->name('feedback.index');
    Route::post('/feedback', [StudentFeedbackController::class, 'store'])->name('feedback.store');

    // Invoices / receipts
    Route::get('/invoices', [\App\Http\Controllers\Student\InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [\App\Http\Controllers\Student\InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/pay', [\App\Http\Controllers\Student\InvoiceController::class, 'pay'])->name('invoices.pay');
    Route::get('/invoices/{invoice}/print', [\App\Http\Controllers\Student\InvoiceController::class, 'print'])->name('invoices.print');

    // Subscription purchase (authenticated)
    Route::post('/plans/purchase', [SubscriptionController::class, 'purchase'])->name('subscription.purchase');

    // AI Chat
    Route::get('/ai/chat', [AiChatController::class, 'index'])->name('ai-chat.index');
    Route::get('/ai/chat/{session}', [AiChatController::class, 'show'])->name('ai-chat.show');
    Route::delete('/ai/chat/{session}', [AiChatController::class, 'destroy'])->name('ai-chat.destroy');
    Route::patch('/ai/chat/{session}', [AiChatController::class, 'rename'])->name('ai-chat.rename');
    Route::patch('/ai/chat/{session}/book', [AiChatController::class, 'attachBook'])->name('ai-chat.attach-book');
    Route::post('/ai/chat/{session}/stream', [AiChatController::class, 'stream'])->middleware('throttle:ai')->name('ai-chat.stream');
    Route::middleware(['ai.access', 'throttle:ai'])->group(function () {
        Route::post('/ai/chat', [AiChatController::class, 'create'])->name('ai-chat.create');
    });

    // AI Exam Engine
    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
    Route::get('/exams/create', [ExamController::class, 'createForm'])->name('exams.create-form');
    Route::get('/exams/{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::get('/exams/{exam}/take', [ExamController::class, 'show'])->name('exams.take');
    Route::get('/exams/{exam}/status', [ExamController::class, 'status'])->name('exams.status');
    Route::post('/exams/{exam}/retry', [ExamController::class, 'retry'])->middleware('throttle:ai')->name('exams.retry');
    Route::post('/exams/{exam}/complete', [ExamController::class, 'complete'])->name('exams.complete');
    Route::get('/exams/{exam}/result', [ExamController::class, 'result'])->name('exams.result');
    Route::post('/exams/{exam}/questions/{question}/explanation', [ExamController::class, 'explanation'])
        ->middleware('throttle:ai')
        ->name('exams.questions.explanation');
    Route::get('/exams/{exam}/pdf', [ExamController::class, 'pdf'])->name('exams.pdf');
    Route::get('/exams/{exam}/print', [ExamController::class, 'print'])->name('exams.print');
    Route::middleware(['ai.access', 'throttle:ai'])->group(function () {
        Route::post('/exams', [ExamController::class, 'create'])->name('exams.create');
    });

    // Student Question Bank Practice, Mock Test Generator, & AI Explainer
    Route::get('/question-bank', [QuestionBankPracticeController::class, 'index'])->name('student.question-bank.index');
    Route::post('/question-bank/{id}/ai-explain', [QuestionBankPracticeController::class, 'aiExplain'])->name('student.question-bank.ai-explain');
    Route::post('/question-bank/{id}/cq-answer', [QuestionBankPracticeController::class, 'cqAnswer'])
        ->middleware('throttle:ai')
        ->name('student.question-bank.cq-answer');
    Route::post('/question-bank/generate-test', [QuestionBankPracticeController::class, 'generateTest'])->name('student.question-bank.generate-test');

    // Mistake Review & Revision Book ("আমার ভুলসমূহ")
    Route::get('/mistakes', [\App\Http\Controllers\Student\MistakeReviewController::class, 'index'])->name('student.mistakes.index');
    Route::post('/mistakes/practice', [\App\Http\Controllers\Student\MistakeReviewController::class, 'practice'])->name('student.mistakes.practice');
    Route::post('/mistakes/reset', [\App\Http\Controllers\Student\MistakeReviewController::class, 'reset'])->name('student.mistakes.reset');

    // AI Flashcard Generator
    Route::get('/flashcards', [FlashcardController::class, 'index'])->name('flashcards.index');
    Route::get('/flashcards/create', [FlashcardController::class, 'createForm'])->name('flashcards.create-form');
    Route::get('/flashcards/{set}', [FlashcardController::class, 'show'])->name('flashcards.show');
    Route::post('/flashcards/{set}/retry', [FlashcardController::class, 'retry'])->middleware('throttle:ai')->name('flashcards.retry');
    Route::delete('/flashcards/{set}', [FlashcardController::class, 'destroy'])->name('flashcards.destroy');
    Route::post('/flashcards/{set}/cards/{flashcard}/review', [FlashcardController::class, 'review'])->name('flashcards.review');
    Route::get('/flashcards/{set}/pdf', [FlashcardController::class, 'pdf'])->name('flashcards.pdf');
    Route::middleware(['ai.access', 'throttle:ai'])->group(function () {
        Route::post('/flashcards', [FlashcardController::class, 'create'])->name('flashcards.create');
    });

    // AI Essay Grader
    Route::get('/essays', [EssayController::class, 'index'])->name('essays.index');
    Route::get('/essays/create', [EssayController::class, 'create'])->name('essays.create-form');
    Route::get('/essays/{essay}', [EssayController::class, 'show'])->name('essays.show');
    Route::get('/essays/{essay}/status', [EssayController::class, 'status'])->name('essays.status');
    Route::post('/essays/{essay}/retry', [EssayController::class, 'retry'])->middleware('throttle:ai')->name('essays.retry');
    Route::middleware(['ai.access', 'throttle:ai'])->group(function () {
        Route::post('/essays', [EssayController::class, 'store'])->name('essays.store');
    });

    // Study Schedule Maker
    Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::get('/schedules/create', [ScheduleController::class, 'create'])->name('schedules.create-form');
    Route::get('/schedules/{schedule}', [ScheduleController::class, 'show'])->name('schedules.show');
    Route::get('/schedules/{schedule}/status', [ScheduleController::class, 'status'])->name('schedules.status');
    Route::post('/schedules/{schedule}/retry', [ScheduleController::class, 'retry'])->middleware('throttle:ai')->name('schedules.retry');
    Route::post('/schedules/{schedule}/progress', [ScheduleController::class, 'markProgress'])->name('schedules.progress');
    Route::get('/schedules/{schedule}/pdf', [ScheduleController::class, 'pdf'])->name('schedules.pdf');
    Route::middleware(['ai.access', 'throttle:ai'])->group(function () {
        Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
    });

    // Leaderboard
    Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');

    // Referrals
    Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');

    // Notifications (bell dropdown)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/push-subscription', [NotificationController::class, 'subscribePush'])->name('notifications.push-subscribe');
    Route::delete('/notifications/push-subscription', [NotificationController::class, 'unsubscribePush'])->name('notifications.push-unsubscribe');
    Route::put('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::put('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');

    // Notification settings (leaderboard opt-out + notification preferences)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile/theme', [ProfileController::class, 'updateTheme'])->name('profile.theme');
    Route::put('/profile/leaderboard-opt-out', [ProfileController::class, 'updateLeaderboardOptOut'])->name('profile.leaderboard-opt-out');
    Route::put('/profile/notification-preferences', [ProfileController::class, 'updateNotificationPreferences'])->name('profile.notification-preferences');

    // Profile settings (account information + password)
    Route::get('/profile/settings', [ProfileController::class, 'settings'])->name('profile.settings');
    Route::match(['put', 'post'], '/profile/info', [ProfileController::class, 'updateProfile'])->name('profile.info');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::get('/profile/export', [ProfileController::class, 'exportData'])->name('profile.export');
    Route::delete('/profile/account', [ProfileController::class, 'deleteAccount'])->name('profile.delete');

    // Coupons / free-access status & discount checkout validation
    Route::post('/coupons/apply', [\App\Http\Controllers\Student\CouponController::class, 'apply'])->name('coupons.apply');
    Route::get('/access', [AccessController::class, 'index'])->name('access.index');
    Route::post('/access/redeem', [AccessController::class, 'redeem'])->name('access.redeem');
});

/*
|--------------------------------------------------------------------------
| ZiniPay gateway callbacks — ZiniPay redirects the browser here (GET) after
| the hosted checkout, so these sit outside the web-guard group (the
| student's session may have expired). Order ownership is re-verified by
| order_number/invoice_id inside the controller, then the invoice is checked
| again server-side against ZiniPay before anything is fulfilled.
|--------------------------------------------------------------------------
*/
Route::match(['get', 'post'], '/wallet/gateway/success', [WalletController::class, 'gatewaySuccess'])->name('wallet.gateway.success');
Route::match(['get', 'post'], '/wallet/gateway/fail', [WalletController::class, 'gatewayFail'])->name('wallet.gateway.fail');
Route::match(['get', 'post'], '/wallet/gateway/cancel', [WalletController::class, 'gatewayCancel'])->name('wallet.gateway.cancel');

/*
|--------------------------------------------------------------------------
| Signed, rate-limited book page image — the ONLY route that ever serves
| rendered PDF content. Reached exclusively via a URL minted by
| ReaderController::pageUrl(), never linked to directly.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:web', 'signed', 'throttle:reader-pages'])
    ->get('/reader/{book}/page/{page}', [ReaderController::class, 'servePage'])
    ->name('reader.page');

/*
|--------------------------------------------------------------------------
| Signed, rate-limited image for a student's own uploaded book — the same
| private-render pipeline as catalog books, scoped to the owner.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:web', 'signed', 'throttle:reader-pages'])
    ->get('/reader/my-book/{myBook}/page/{page}', [MyBookReaderController::class, 'servePage'])
    ->name('my-books.reader.page');
