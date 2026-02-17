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
 
namespace Plugins\EduPlugin\Models;

use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    /**
     * Legacy WP table
     */
    protected $table = 'EduPlugin_unit';

    /**
     * Primary key
     */
    protected $primaryKey = 'unitID';

    /**
     * WP tables do not use timestamps
     */
    public $timestamps = false;

    /**
     * Mass assignable fields
     */
    protected $fillable = [
        'unitID',
        'unitTitle',
        'courseID', // or domainID if referencing course
        'lang',
        'creator',
    ];

    /**
     * Relation: unit belongs to course (domain)
     */
    public function course()
    {
        return $this->belongsTo(Course::class, 'courseID', 'domainID');
    }

    /**
     * Relation: unit has many DomainCourseUnit entries
     */
    public function domainCourseUnits()
    {
        return $this->hasMany(DomainCourseUnit::class, 'unitID', 'unitID');
    }

    /**
     * Relation: unit has many questions
     */
    public function questions()
    {
        return $this->hasMany(Question::class, 'unitID', 'unitID');
    }
}
