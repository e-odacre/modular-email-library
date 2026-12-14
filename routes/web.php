<?php

use App\Http\Controllers\AgentPreviewController;
use App\Http\Controllers\StudioController;
use App\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;
use Laravel\Boost\Middleware\InjectBoost;

Route::get('/', [StudioController::class, 'index'])->name('studio.home');
// Signed: only a link preview_email handed out opens a draft, so draft ids cannot be guessed.
Route::get('/agent-drafts/{draft}/preview', AgentPreviewController::class)
    ->middleware('signed')->withoutMiddleware(InjectBoost::class)->name('agent.preview');
Route::get('/{library}', [StudioController::class, 'index'])
    ->whereIn('library', ['emails', 'recipes', 'components', 'brands', 'drafts'])->name('studio.library');
Route::get('/new-email', [WorkflowController::class, 'create'])->name('workflow.create');
Route::post('/new-email', [WorkflowController::class, 'store'])->name('workflow.store');
Route::get('/builds/{id}', [StudioController::class, 'show'])
    ->defaults('kind', 'draft')->where('id', '[a-z0-9-]+')->name('studio.draft');
Route::get('/recipes/{id}', [StudioController::class, 'show'])
    ->defaults('kind', 'recipe')->where('id', '[a-z0-9-]+')->name('studio.recipe');
Route::get('/components/{id}', [StudioController::class, 'show'])
    ->defaults('kind', 'component')->where('id', '[a-z0-9-]+/[a-z0-9-]+')->name('studio.component');
Route::get('/{id}', [StudioController::class, 'show'])
    ->defaults('kind', 'email')->where('id', '(?:flows|campaigns|examples)/[a-zA-Z0-9_-]+')->name('studio.email');
Route::get('/frame/{kind}/{id}', [StudioController::class, 'frame'])
    ->whereIn('kind', ['email', 'recipe', 'component', 'draft'])->where('id', '[a-zA-Z0-9_/-]+')
    ->withoutMiddleware(InjectBoost::class)->name('studio.frame');
Route::get('/studio/revision', [StudioController::class, 'revision'])->name('studio.revision');
Route::get('/studio/{asset}', [StudioController::class, 'asset'])->name('studio.asset');
Route::get('/brands/{brand}', [StudioController::class, 'brand'])
    ->where('brand', '[a-z0-9-]+')->name('studio.collection');
Route::get('/brand-designs/{brand}/{group}/{id}', [StudioController::class, 'brandItem'])
    ->where('brand', '[a-z0-9-]+')->whereIn('group', ['blocks', 'emails'])->where('id', '[a-z0-9-]+')->name('studio.collection.item');
Route::get('/brands/{brand}/{artifact}', [StudioController::class, 'collection'])
    ->where('brand', '[a-z0-9-]+')->where('artifact', '.+')
    ->withoutMiddleware(InjectBoost::class)->name('studio.collection.artifact');

Route::get('test', [StudioController::class, 'test']);
