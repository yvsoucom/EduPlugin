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
 
namespace Plugins\EduPlugin\Http\Controllers;

use App\Http\Controllers\Controller;   // ✅ THIS LINE FIXES IT

use Illuminate\Http\Request;
use Plugins\EduPlugin\Services\ExamService;
use Plugins\EduPlugin\Services\UnitService;
use Plugins\EduPlugin\Services\KnowledgeService;
use Plugins\EduPlugin\Models\ExamScore;
use Plugins\EduPlugin\Models\UserAlias;
use Illuminate\Support\Facades\Auth;
class ExamController extends Controller
{
    protected $examService;
    protected $unitService;
    protected $knowledgeService;

    public function __construct(
        ExamService $examService,
        UnitService $unitService,
        KnowledgeService $knowledgeService
    ) {
        $this->examService = $examService;
        $this->unitService = $unitService;
        $this->knowledgeService = $knowledgeService;
    }

    // Show unit and knowledge info for creating questions
    public function showUnit(Request $request)
    {
        $groupId = $request->input('groupid');
        $unitId = $request->input('unitid');

        $examTypes = $this->examService->getExamTypes($request->input('lang', 1));
        $knowledgeList = $this->knowledgeService->getKnowledgeByUnit($groupId, $request->input('lang', 1), $unitId);
        $unitName = $this->unitService->getUnitName($groupId, $request->input('lang', 1), $unitId);

        return view('edu.exams.unit', compact('groupId', 'unitId', 'examTypes', 'knowledgeList', 'unitName'));
    }

     
  
    public function index()
    {
        $user = Auth::user();
        $lang = session('lang', 1); // default language
        $groupIds = ExamScore::where('lang', $lang)
            ->where('checker', $user->username)
            ->distinct()
            ->pluck('domainID');

        $examScores = ExamScore::where('lang', $lang)
            ->where('checker', $user->username)
            ->with('exam')
            ->get();

        return view('exams.index', compact('groupIds', 'examScores', 'lang'));
    }

    public function filter(Request $request)
    {
        $user = Auth::user();
        $lang = session('lang', 1);
        $groupId = $request->input('choosegroupid');

        $examScores = ExamScore::where('lang', $lang)
            ->where('checker', $user->username)
            ->when($groupId, fn($q) => $q->where('domainID', $groupId))
            ->with('exam')
            ->get();

        return view('exams.index', compact('examScores', 'groupId', 'lang'));
    }

    public function review(ExamScore $examScore)
    {
        $user = Auth::user();

        $exam = $examScore->exam;
        $alias = UserAlias::where('username', $examScore->user)->first();
        $username = $alias ? $alias->name : $examScore->user;

        return view('exams.review', compact('examScore', 'exam', 'username'));
    }

    public function grade(Request $request, ExamScore $examScore)
    {
        $data = $request->validate([
            'score' => 'required|numeric|min:0',
            'comments' => 'nullable|string'
        ]);

        $examScore->update([
            'score' => $data['score'],
            'comments' => $data['comments'] ?? ''
        ]);

        return redirect()->route('exams.index')->with('success', 'Exam graded successfully');
    }
}
 
