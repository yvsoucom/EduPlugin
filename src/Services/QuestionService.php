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
 
 
namespace Plugins\EduPlugin\Services;

use Plugins\EduPlugin\Models\Question;
use Plugins\EduPlugin\Models\DomainCourseExam;
use Plugins\EduPlugin\Models\SubQuestionChoice;
 


class QuestionService
{
    public function getQuestion($questionId, $groupId, $status)
    {
        $query = DomainCourseExam::where('questionid', $questionId)
                 ->where('domainID', $groupId);

        return $query->first();
    }

    public function addQuestion(array $data)
    {
        // $data: ['title', 'answer', 'groupId', 'examType', 'knowledgeId', 'unitId', 'lang', 'qtype', 'auto']
        $question = Question::create([
            'question' => $data['title'],
            'answer'   => $data['answer']
        ]);

        DomainCourseExam::create([
            'questionid'       => $question->id,
            'questiontype'     => $data['qtype'],
            'domainID'         => $data['groupId'],
            'questioncreator'  => auth()->user()->name,
            'status'           => 0,
            'examType'         => $data['examType'],
            'knowledgeID'      => $data['knowledgeId'],
            'unitID'           => $data['unitId'],
            'lang'             => $data['lang'],
        ]);

        return $question;
    }

    public function updateQuestion($questionId, array $data)
    {
        $question = Question::find($questionId);
        $question->question = $data['title'];
        $question->save();

        // update subquestions
        SubQuestionChoice::where('questionid', $questionId)->delete();
        foreach ($data['subquestions'] as $idx => $sub) {
            SubQuestionChoice::create([
                'questionid'   => $questionId,
                'subquestionid'=> $idx,
                'subquestion'  => $sub['subtitle'],
                'subAnswer'    => $sub['answer']
            ]);
        }
        return $question;
    }

    public function deleteQuestion($questionId)
    {
        Question::destroy($questionId);
        DomainCourseExam::where('questionid', $questionId)->delete();
        SubQuestionChoice::where('questionid', $questionId)->delete();
    }

    public function getQuestionTypes($groupId, $lang, $auto)
    {
        // original getdomainCourseQuestionTypeparas()
        return DomainCourseExam::join('domainQuestionType as b', 'domainCourseQuestionType.questionType', '=', 'b.questionType')
                 ->where('domainCourseQuestionType.domainID', $groupId)
                 ->where('domainCourseQuestionType.lang', $lang)
                 ->where('b.qautotype', $auto)
                 ->where('b.subtype', 0)
                 ->select('b.questionName','domainCourseQuestionType.questionType')
                 ->get();
    }
}
