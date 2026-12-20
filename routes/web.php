<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\RsvpController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'home']);
Route::get('/robots.txt', [PublicController::class, 'robots']);
Route::get('/evenement.ics', [PublicController::class, 'ics']);

Route::get('/rsvp', [RsvpController::class, 'create']);
Route::post('/rsvp', [RsvpController::class, 'store']);
Route::get('/merci', [RsvpController::class, 'thanks']);
Route::get('/reponse/{token}', [RsvpController::class, 'edit']);
Route::post('/reponse/{token}', [RsvpController::class, 'update']);

Route::get('/admin/login', [AdminController::class, 'loginForm']);
Route::post('/admin/login', [AdminController::class, 'login']);
Route::post('/admin/logout', [AdminController::class, 'logout']);
Route::get('/admin', [AdminController::class, 'dashboard']);
Route::post('/admin/inscriptions', [AdminController::class, 'toggleRegistrations']);
Route::post('/admin/infos', [AdminController::class, 'saveInfos']);
Route::post('/admin/telegram-test', [AdminController::class, 'telegramTest']);
Route::post('/admin/reponses/{id}/supprimer', [AdminController::class, 'deleteReply'])->whereNumber('id');
Route::get('/admin/ajouter', [RsvpController::class, 'adminCreate']);
Route::post('/admin/ajouter', [RsvpController::class, 'adminStore']);
Route::post('/admin/equipe', [AdminController::class, 'saveTeamMember']);
Route::post('/admin/equipe/{id}/supprimer', [AdminController::class, 'deleteTeamMember'])->whereNumber('id');
Route::get('/admin/export.csv', [AdminController::class, 'exportHouseholds']);
Route::get('/admin/export-personnes.csv', [AdminController::class, 'exportPeople']);
