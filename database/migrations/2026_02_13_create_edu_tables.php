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
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEduTables extends Migration
{
    public function up()
    {
        Schema::create('domain_questions', function (Blueprint $table) {
            $table->id();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->timestamps();
        });

        Schema::create('domain_course_exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('domain_questions')->cascadeOnDelete();
            $table->integer('question_type');
            $table->string('domain_id');
            $table->string('question_creator');
            $table->integer('status');
            $table->integer('exam_type');
            $table->integer('knowledge_id');
            $table->integer('unit_id');
            $table->string('lang')->default('en');
            $table->timestamps();
        });

        Schema::create('domain_sub_question_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('domain_questions')->cascadeOnDelete();
            $table->integer('subquestion_id')->nullable();
            $table->text('subquestion');
            $table->text('subAnswer')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('domain_sub_question_choices');
        Schema::dropIfExists('domain_course_exams');
        Schema::dropIfExists('domain_questions');
    }
}
