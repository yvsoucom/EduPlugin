<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

/*
 * Legacy EduPlugin routes are deliberately quarantined.
 *
 * These routes depend on the Core application's web session, Auth facade,
 * and legacy controllers. They must not be registered in Core or in the
 * isolated plugin runtime. The future isolated runtime needs a separate,
 * reviewed REST surface using the plugin-bound Core delegation contract.
 */
