<?php

use App\Http\Controllers\Admin\BriefFormController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\JourneyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesignStudioController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\MediaAssetController;
use App\Http\Controllers\ProjectCommentController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectStageController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Projects
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/board', BoardController::class)->name('projects.board');
    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::patch('projects/{project}', [ProjectController::class, 'update'])->name('projects.update');

    Route::post('projects/{project}/advance', [ProjectStageController::class, 'advance'])->name('projects.advance');
    Route::post('projects/{project}/move', [ProjectStageController::class, 'move'])->name('projects.move');
    Route::patch('projects/{project}/status', [ProjectStageController::class, 'status'])->name('projects.status');
    Route::put('projects/{project}/members', [ProjectMemberController::class, 'update'])->name('projects.members.update');
    Route::post('projects/{project}/comments', [ProjectCommentController::class, 'store'])->name('projects.comments.store');

    // AI design studio
    Route::post('projects/{project}/concepts', [DesignStudioController::class, 'generate'])->name('projects.concepts.generate');
    Route::scopeBindings()->group(function () {
        Route::post('projects/{project}/concepts/{concept}/messages', [DesignStudioController::class, 'chat'])->name('projects.concepts.chat');
        Route::post('projects/{project}/concepts/{concept}/approve', [DesignStudioController::class, 'approve'])->name('projects.concepts.approve');
    });
    Route::post('projects/{project}/production', [DesignStudioController::class, 'production'])->name('projects.production.store');
    Route::get('concepts/{concept}/label.svg', [DesignStudioController::class, 'label'])->name('concepts.label');
    Route::get('concepts/{concept}/mockup.svg', [DesignStudioController::class, 'mockup'])->name('concepts.mockup');
    Route::get('production/{document}/cutter-guide.svg', [DesignStudioController::class, 'cutterGuide'])->name('production.cutter-guide');

    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    // Media library
    Route::get('media', [MediaAssetController::class, 'index'])->name('media.index');
    Route::post('media', [MediaAssetController::class, 'store'])->name('media.store');
    Route::patch('media/{asset}', [MediaAssetController::class, 'update'])->name('media.update');
    Route::delete('media/{asset}', [MediaAssetController::class, 'destroy'])->name('media.destroy');
    Route::get('media/{asset}/file', [MediaAssetController::class, 'file'])->name('media.file');

    // Inbox and flags
    Route::get('inbox', [InboxController::class, 'index'])->name('inbox');
    Route::post('inbox/read', [InboxController::class, 'markRead'])->name('inbox.read');
    Route::post('action-items/{item}/resolve', [InboxController::class, 'resolve'])->name('action-items.resolve');

    // Director-only set-up
    Route::middleware('can:manage-platform')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('forms', BriefFormController::class)->except('show');
        Route::resource('journeys', JourneyController::class)->except('show');
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('users/{user}/invite', [UserController::class, 'invite'])->name('users.invite');
        Route::resource('companies', CompanyController::class)->only(['index', 'store', 'update', 'destroy']);
    });
});

require __DIR__.'/settings.php';
