<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/reedcrm_project_model.lib.php
 * \ingroup reedcrm
 * \brief   Project templates: the projects carrying the template tag, whose team, tasks and description fill an
 *          opportunity when it is won
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once __DIR__ . '/reedcrm_project_contact.lib.php';

/**
 * Id of the tag marking the project templates, created when it is missing and a user is given.
 *
 * The id is kept in a constant, but the tag can be deleted from the categories pages: it is then looked up by its
 * label before being created again, so a tag made by hand is reused, not doubled.
 *
 * @param  DoliDB    $db   Database handler
 * @param  User|null $user User creating the tag, null to only read the existing one
 * @return int             Tag id, 0 when there is none (or its creation failed)
 */
function reedcrm_project_model_get_tag_id(DoliDB $db, ?User $user = null): int
{
    global $conf, $langs;

    $category = new Categorie($db);
    $tagId    = getDolGlobalInt('REEDCRM_PROJECT_MODEL_TAG_ID');
    if ($tagId > 0 && $category->fetch($tagId) > 0 && $category->type == $category->MAP_ID[Categorie::TYPE_PROJECT]) {
        return $tagId;
    }
    if ($user === null) {
        return 0;
    }

    $langs->load('reedcrm@reedcrm');
    $label    = $langs->transnoentities('ProjectModelTag');
    $category = new Categorie($db);
    if ($category->fetch(0, $label, Categorie::TYPE_PROJECT) > 0) {
        $tagId = (int) $category->id;
    } else {
        $category->label   = $label;
        $category->type    = Categorie::TYPE_PROJECT;
        $category->visible = 1;
        $tagId             = $category->create($user);
    }

    // Never store the negative error code of create(): the tag would look configured and never be retried
    if ($tagId <= 0) {
        return 0;
    }
    dolibarr_set_const($db, 'REEDCRM_PROJECT_MODEL_TAG_ID', $tagId, 'integer', 0, '', $conf->entity);

    return $tagId;
}

/**
 * SQL condition, true when the project of the given alias is a template the user may read.
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  User the templates are for
 * @param  string $alias Alias of the project table
 * @return string        SQL condition, never true when no template tag exists
 */
function reedcrm_project_model_sql_condition(DoliDB $db, User $user, string $alias): string
{
    $condition = 'EXISTS (SELECT 1 FROM ' . $db->prefix() . 'categorie_project AS cpmodel WHERE cpmodel.fk_project = ' . $alias . '.rowid AND cpmodel.fk_categorie = ' . reedcrm_project_model_get_tag_id($db) . ')';

    // Same rule as the project list of Dolibarr: the public projects and those the user is a contact of
    if (!$user->hasRight('projet', 'all', 'lire')) {
        $project    = new Project($db);
        $condition .= ' AND ' . $alias . '.rowid IN (' . $db->sanitize((string) $project->getProjectsAuthorizedForUser($user, 0, 1)) . ')';
    }

    return $condition;
}

/**
 * Project templates offered when an opportunity is won. A closed template is put away: it is offered no more.
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user User the templates are for
 * @return array<int, array{label: string, tasks: int}> Label and number of tasks of each template, by project id
 */
function reedcrm_project_model_get_models(DoliDB $db, User $user): array
{
    $models = [];
    if (!$user->hasRight('projet', 'lire') || reedcrm_project_model_get_tag_id($db) <= 0) {
        return $models;
    }

    $sql  = 'SELECT p.rowid, p.ref, p.title,';
    $sql .= ' (SELECT COUNT(*) FROM ' . $db->prefix() . 'projet_task AS pt WHERE pt.fk_projet = p.rowid) AS nb_tasks';
    $sql .= ' FROM ' . $db->prefix() . 'projet AS p';
    $sql .= ' WHERE p.entity IN (' . getEntity('project') . ')';
    $sql .= ' AND p.fk_statut <> ' . Project::STATUS_CLOSED;
    $sql .= ' AND ' . reedcrm_project_model_sql_condition($db, $user, 'p');
    $sql .= ' ORDER BY p.title, p.ref';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $models[(int) $obj->rowid] = [
                'label' => dol_strlen((string) $obj->title) > 0 ? (string) $obj->title : (string) $obj->ref,
                'tasks' => (int) $obj->nb_tasks,
            ];
        }
        $db->free($resql);
    }

    return $models;
}

/**
 * Template each project was filled from, in a single query for a page of projects.
 *
 * @param  DoliDB $db         Database handler
 * @param  int[]  $projectIds Projects looked at
 * @return array<int, string> Label of the template by project id, only the projects filled from one
 */
function reedcrm_project_model_get_applied(DoliDB $db, array $projectIds): array
{
    $applied = [];
    if (empty($projectIds)) {
        return $applied;
    }

    $sql  = 'SELECT ee.fk_target, p.ref, p.title FROM ' . $db->prefix() . 'element_element AS ee';
    $sql .= ' INNER JOIN ' . $db->prefix() . 'projet AS p ON p.rowid = ee.fk_source';
    $sql .= " WHERE ee.sourcetype = 'project' AND ee.targettype = 'project'";
    $sql .= ' AND ee.fk_target IN (' . $db->sanitize(implode(',', array_map('intval', $projectIds))) . ')';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $applied[(int) $obj->fk_target] = dol_strlen((string) $obj->title) > 0 ? (string) $obj->title : (string) $obj->ref;
        }
        $db->free($resql);
    }

    return $applied;
}

/**
 * Number of tasks as written beside a template.
 *
 * @param  int    $count Number of tasks
 * @return string        Text, not escaped
 */
function reedcrm_project_model_tasks_label(int $count): string
{
    global $langs;

    if ($count <= 0) {
        return $langs->transnoentities('ProjectModelNoTask');
    }

    return $langs->transnoentities($count > 1 ? 'ProjectModelTasks' : 'ProjectModelTask', (string) $count);
}

/**
 * Names of the users a template gives to the project, for the template list.
 *
 * @param  Project  $model Template
 * @return string[]        Names, not escaped
 */
function reedcrm_project_model_get_team_names(Project $model): array
{
    $contacts = $model->liste_contact(-1, 'internal', 0, '', 1);
    $names    = [];
    foreach (is_array($contacts) ? $contacts : [] as $contact) {
        if ($contact['code'] !== 'SALESREPINTERNAL') {
            // Once each, whatever the number of roles
            $names[(int) $contact['id']] = dolGetFirstLastname((string) $contact['firstname'], (string) $contact['lastname']);
        }
    }

    return $names;
}

/**
 * Date of a task of the template brought to the project: as many days after today as it was after the start of the
 * template, at the same time of the day.
 *
 * Counted in days, not in seconds: a change of clock in between would move the task by an hour, so by a day.
 *
 * @param  int $date  Date of the task in the template
 * @param  int $start First day of the template, at midnight
 * @param  int $today First day of the project, at midnight
 * @return int        Date of the task in the project
 */
function reedcrm_project_model_shift_date(int $date, int $start, int $today): int
{
    $midnight = dol_get_first_hour($date);
    $days     = (int) round(($midnight - $start) / 86400);

    return dol_time_plus_duree($today, $days, 'd') + ($date - $midnight);
}

/**
 * Copy the users of the template team who are still active, each one with their role.
 *
 * The external contacts stay behind: they belong to the third party of the template. So does its sales
 * representative: the one of the opportunity keeps it.
 *
 * @param  Project|Task $from Template, or one of its tasks
 * @param  Project|Task $to   Project, or the matching task
 * @return bool               False on error, told by $to->error
 */
function reedcrm_project_model_copy_team(CommonObject $from, CommonObject $to): bool
{
    $contacts = $from->liste_contact(-1, 'internal', 0, '', 1);
    if (!is_array($contacts)) {
        $to->error = $from->error;
        return false;
    }

    foreach ($contacts as $contact) {
        if ($contact['code'] === 'SALESREPINTERNAL') {
            continue;
        }
        // 0 when the user already has this role on the project
        if ($to->add_contact((int) $contact['id'], (string) $contact['code'], 'internal') < 0) {
            return false;
        }
    }

    return true;
}

/**
 * Keep the sale to the user it goes to, before the project leader of a template comes in.
 *
 * An opportunity without a sales representative goes to its project leader, then to its creator, in the sales figures
 * (ReedcrmSalesIndicators::loadOpportunities()) as in the Pipeline: the leader of the template, who carries the
 * project out, would take the sale at the very moment it is won. Its creator is then written as its sales
 * representative.
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    User winning the opportunity
 * @param  Project $project Project to fill
 * @param  Project $model   Template
 * @return bool             False on error, told by $project->error
 */
function reedcrm_project_model_keep_sales_rep(DoliDB $db, User $user, Project $project, Project $model): bool
{
    if (empty($model->liste_contact(-1, 'internal', 1, 'PROJECTLEADER', 1))) {
        return true;
    }
    foreach (['SALESREPINTERNAL', 'PROJECTLEADER'] as $code) {
        if (!empty($project->liste_contact(-1, 'internal', 1, $code))) {
            return true;
        }
    }

    $creator = new User($db);
    if ((int) $project->user_author_id <= 0 || $creator->fetch((int) $project->user_author_id) <= 0) {
        return true;
    }

    return reedcrm_project_set_sales_rep($db, $project, (int) $creator->id, $user) > 0;
}

/**
 * Copy the tasks of the template into the project: same tree, same people, progress back to zero, no time spent.
 *
 * Project::createFromClone() is of no use here, it makes a new project: the opportunity won is the project to fill.
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    User winning the opportunity
 * @param  Project $project Project to fill
 * @param  Project $model   Template
 * @return array{tasks: int, error: string} Number of tasks created, error ('' when none)
 */
function reedcrm_project_model_copy_tasks(DoliDB $db, User $user, Project $project, Project $model): array
{
    $taskStatic = new Task($db);
    $modelTasks = $taskStatic->getTasksArray(null, null, $model->id);
    if (!is_array($modelTasks)) {
        return ['tasks' => 0, 'error' => $taskStatic->error ?: $db->lasterror()];
    }

    // Without a start date, the template starts with its first task
    $starts = [];
    if (!empty($model->date_start)) {
        $starts[] = (int) $model->date_start;
    } else {
        foreach ($modelTasks as $modelTask) {
            if (!empty($modelTask->date_start)) {
                $starts[] = (int) $modelTask->date_start;
            }
        }
    }
    $start = !empty($starts) ? dol_get_first_hour(min($starts)) : 0;
    $today = dol_get_first_hour(dol_now());

    // All the tasks first: a parent may come after its children in the list
    $newIds = [];
    foreach ($modelTasks as $modelTask) {
        $newId = $taskStatic->createFromClone($user, $modelTask->id, $project->id, 0, false, false, false, false, true, false);
        if ($newId <= 0) {
            return ['tasks' => 0, 'error' => $taskStatic->error];
        }
        $newIds[(int) $modelTask->id] = $newId;
    }

    foreach ($modelTasks as $modelTask) {
        $source = new Task($db);
        $task   = new Task($db);
        if ($source->fetch((int) $modelTask->id) <= 0 || $task->fetch($newIds[(int) $modelTask->id]) <= 0) {
            return ['tasks' => 0, 'error' => $source->error ?: $task->error];
        }

        $task->fk_task_parent = $newIds[(int) $source->fk_task_parent] ?? 0;
        if (!empty($source->date_start) && $start > 0) {
            $task->date_start = reedcrm_project_model_shift_date((int) $source->date_start, $start, $today);
        }
        if (!empty($source->date_end) && $start > 0) {
            $task->date_end = reedcrm_project_model_shift_date((int) $source->date_end, $start, $today);
        }
        // The creation of the task has just been told, not a change on top of it
        if ($task->update($user, 1) <= 0) {
            return ['tasks' => 0, 'error' => $task->error ?: implode(', ', $task->errors)];
        }
        if (!reedcrm_project_model_copy_team($source, $task)) {
            return ['tasks' => 0, 'error' => $task->error];
        }
    }

    return ['tasks' => count($newIds), 'error' => ''];
}

/**
 * Fill a project from a template: its team, its tasks, and its description when the project has none.
 *
 * A project is filled once. One won again after having been opened again keeps the tasks it was given the first time.
 *
 * @param  DoliDB  $db      Database handler
 * @param  User    $user    User winning the opportunity
 * @param  Project $project Project to fill
 * @param  int     $modelId Template picked
 * @return array{message: string, error: string} What was done ('' when nothing was), error ('' when none)
 */
function reedcrm_project_model_apply(DoliDB $db, User $user, Project $project, int $modelId): array
{
    global $langs;

    $langs->load('reedcrm@reedcrm');

    if (!empty(reedcrm_project_model_get_applied($db, [(int) $project->id]))) {
        return ['message' => '', 'error' => ''];
    }

    // Checked against the list, not only fetched: the id comes from the page
    $models = reedcrm_project_model_get_models($db, $user);
    $model  = new Project($db);
    if (!isset($models[$modelId]) || $modelId === (int) $project->id || $model->fetch($modelId) <= 0) {
        return ['message' => '', 'error' => $langs->transnoentities('ProjectModelNotFound')];
    }

    $db->begin();

    $error = '';
    if (!reedcrm_project_model_keep_sales_rep($db, $user, $project, $model) || !reedcrm_project_model_copy_team($model, $project)) {
        $error = $project->error;
    }

    $tasks = 0;
    if ($error === '') {
        $result = reedcrm_project_model_copy_tasks($db, $user, $project, $model);
        $tasks  = $result['tasks'];
        $error  = $result['error'];
    }

    if ($error === '' && trim((string) $project->description) === '' && trim((string) $model->description) !== '') {
        if ($project->setValueFrom('description', $model->description, '', null, 'text', '', $user) <= 0) {
            $error = $project->error;
        }
    }
    if ($error === '' && $tasks > 0 && empty($project->usage_task)) {
        if ($project->setValueFrom('usage_task', 1, '', null, 'int', '', $user) <= 0) {
            $error = $project->error;
        }
    }
    // The link keeps the template used, see reedcrm_project_model_get_applied()
    if ($error === '' && $project->add_object_linked('project', $modelId, $user, 1) <= 0) {
        $error = $project->error;
    }

    if ($error !== '') {
        $db->rollback();
        return ['message' => '', 'error' => $langs->transnoentities('ProjectModelError', $error)];
    }

    $db->commit();

    return ['message' => $langs->transnoentities('ProjectModelApplied', $models[$modelId]['label'], reedcrm_project_model_tasks_label($tasks)), 'error' => ''];
}
