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
use Plugins\EduPlugin\Services\QuestionService;
use Plugins\EduPlugin\Services\SubQuestionService;
use Plugins\EduPlugin\Services\ExamService;
use Plugins\EduPlugin\Services\UnitService;
use Plugins\EduPlugin\Services\KnowledgeService;

class QuestionController extends Controller
{
    protected $questionService;
    protected $subQuestionService;
    protected $examService;
    protected $unitService;
    protected $knowledgeService;

    public function __construct(
        QuestionService $questionService,
        SubQuestionService $subQuestionService,
        ExamService $examService,
        UnitService $unitService,
        KnowledgeService $knowledgeService
    ) {
        $this->questionService = $questionService;
        $this->subQuestionService = $subQuestionService;
        $this->examService = $examService;
        $this->unitService = $unitService;
        $this->knowledgeService = $knowledgeService;
    }

    // Show a question
    public function show(Request $request)
    {
        $groupId = $request->input('groupid');
        $questionId = $request->input('id');
        $status = $request->input('status');
        $auto = $request->input('auto', 1); // default auto

        $question = $this->questionService->getQuestion($questionId, $groupId, $status);
        if (!$question) {
            return redirect()->back()->withErrors('Question not found or permission denied.');
        }

        $subQuestions = $this->subQuestionService->getSubQuestions($questionId);

        $examName = $this->examService->getExamName($groupId, $question->examType);
        $unitName = $this->unitService->getUnitName($groupId, $question->lang, $question->unitID);
        $knowledgeName = $this->knowledgeService->getKnowledge($groupId, $question->lang, $question->knowledgeID, $question->unitID);

        return view('edu.questions.show', compact(
            'question', 'subQuestions', 'examName', 'unitName', 'knowledgeName', 'auto'
        ));
    }

    // Add a new question
    public function create(Request $request)
    {
        $groupId = $request->input('groupid');
        $unitId = $request->input('unitid');
        $auto = $request->input('auto', 1);

        $examTypes = $this->examService->getExamTypes($request->input('lang', 1));
        $knowledgeList = $this->knowledgeService->getKnowledgeByUnit($groupId, $request->input('lang', 1), $unitId);
        $questionTypes = $this->questionService->getQuestionTypes($groupId, $request->input('lang', 1), $auto);

        return view('edu.questions.create', compact('groupId', 'unitId', 'auto', 'examTypes', 'knowledgeList', 'questionTypes'));
    }

    // Store new question
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'      => 'required|string',
            'answer'     => 'nullable|string',
            'qtype'      => 'required|integer',
            'examtype'   => 'required|integer',
            'qknowledge' => 'required|integer',
            'unitid'     => 'required|integer',
            'auto'       => 'required|boolean',
        ]);

        $this->questionService->addQuestion([
            'title'       => $data['title'],
            'answer'      => $data['answer'] ?? '',
            'groupId'     => $request->input('groupid'),
            'examType'    => $data['examtype'],
            'knowledgeId' => $data['qknowledge'],
            'unitId'      => $data['unitid'],
            'lang'        => $request->input('lang', 1),
            'qtype'       => $data['qtype'],
            'auto'        => $data['auto'],
        ]);

        return redirect()->route('edu.questions.create', ['groupid' => $request->input('groupid'), 'unitid' => $request->input('unitid')])
                         ->with('success', 'Question added successfully.');
    }

    // Update existing question
    public function update(Request $request, $questionId)
    {
        $data = $request->validate([
            'title'        => 'required|string',
            'subquestions' => 'required|array',
            'subquestions.*.subtitle' => 'required|string',
            'subquestions.*.answer'   => 'required|string',
        ]);

        $this->questionService->updateQuestion($questionId, $data);

        return redirect()->back()->with('success', 'Question updated successfully.');
    }

    // Delete a question
    public function destroy($questionId)
    {
        $this->questionService->deleteQuestion($questionId);
        return redirect()->back()->with('success', 'Question deleted successfully.');
    }
}
 