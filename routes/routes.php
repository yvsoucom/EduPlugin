<?php
/**
* SPDX-FileCopyrightText: (c) 2025  Hangzhou Domain Zones Technology Co., Ltd.
* SPDX-FileContributor: Lican Huang
* @created 2026-02-13
*
* SPDX-License-Identifier: GPL-3.0-or-later
* License: Dual Licensed – GPLv3 or Commercial
*
* This program is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* This program is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* As an alternative to GPLv3, commercial licensing is available for organizations
* or individuals requiring proprietary usage, private modifications, or support.
*
* Contact: yvsoucom@gmail.com
* GPL License: https://www.gnu.org/licenses/gpl-3.0.html
*/
use Illuminate\Support\Facades\Route;
use Edu\Http\Controllers\QuestionController;
use Edu\Http\Controllers\ExamController;

Route::prefix('edu')->middleware(['web', 'auth'])->group(function () {
    Route::get('questions/{groupId}', [QuestionController::class, 'index'])->name('edu.questions.index');
    Route::get('questions/{groupId}/add', [QuestionController::class, 'create'])->name('edu.questions.create');
    Route::post('questions/{groupId}/add', [QuestionController::class, 'store'])->name('edu.questions.store');
    Route::get('questions/{groupId}/{questionId}/edit', [QuestionController::class, 'edit'])->name('edu.questions.edit');
    Route::post('questions/{groupId}/{questionId}/update', [QuestionController::class, 'update'])->name('edu.questions.update');
    Route::post('questions/{groupId}/{questionId}/delete', [QuestionController::class, 'destroy'])->name('edu.questions.destroy');
 

    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
    Route::post('/exams/filter', [ExamController::class, 'filter'])->name('exams.filter');
    Route::get('/exams/{examScore}/review', [ExamController::class, 'review'])->name('exams.review');
    Route::post('/exams/{examScore}/grade', [ExamController::class, 'grade'])->name('exams.grade');

    Route::middleware(['web', 'auth'])->group(function () {
        Route::get('/edu/exams', [ExamController::class, 'index']);
    });

    });
