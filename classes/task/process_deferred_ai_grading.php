<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

namespace qtype_essayautograde\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Processes essayautograde attempts whose AI grading was deferred at submission time.
 *
 * @package    qtype_essayautograde
 * @copyright  2026 Sam Patterson
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_deferred_ai_grading extends \core\task\scheduled_task {

    /** @var string Component name. */
    protected const COMPONENT = 'qtype_essayautograde';

    /** @var int Seconds after which a processing marker is considered abandoned. */
    protected const PROCESSING_TIMEOUT = 3600;

    /**
     * Get the task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskprocessdeferredaigrading', self::COMPONENT);
    }

    /**
     * Run the scheduled task.
     */
    public function execute() {
        global $CFG;

        require_once($CFG->dirroot.'/question/engine/lib.php');
        require_once($CFG->dirroot.'/mod/quiz/locallib.php');

        if (! $this->is_deferred_grading_enabled()) {
            mtrace('Deferred essayautograde AI grading is disabled.');
            return;
        }

        if (! $this->is_within_processing_window()) {
            mtrace('Deferred essayautograde AI grading is outside the configured processing window.');
            return;
        }

        if (class_exists('\\core\\cron')) {
            \core\cron::setup_user(get_admin());
        }

        $lockfactory = \core\lock\lock_config::get_lock_factory('qtype_essayautograde_deferred_ai');
        $lock = $lockfactory->get_lock('process', 1);
        if (! $lock) {
            mtrace('Deferred essayautograde AI grading is already running.');
            return;
        }

        try {
            $maxperrun = max(1, (int)$this->get_config_value('deferredmaxperrun', 25));
            $maxretries = max(0, (int)$this->get_config_value('deferredmaxretries', 3));
            $retrydelay = max(0, (int)$this->get_config_value('deferredretrydelay', 900));
            $records = $this->get_pending_records($maxperrun, $maxretries);

            if (! $records) {
                mtrace('No deferred essayautograde AI grading records are pending.');
                return;
            }

            $processed = 0;
            foreach ($records as $record) {
                try {
                    $this->process_record($record);
                    $processed++;
                } catch (\Throwable $e) {
                    $this->mark_error($record, $e, $retrydelay, $maxretries);
                    mtrace('Deferred essayautograde AI grading failed for question attempt '.
                            $record->questionattemptid.': '.$e->getMessage());
                }
            }

            mtrace("Processed {$processed} deferred essayautograde AI grading record(s).");
        } finally {
            $lock->release();
        }
    }

    /**
     * Is the task enabled in plugin settings?
     *
     * @return bool
     */
    protected function is_deferred_grading_enabled() {
        return (bool)(int)$this->get_config_value('deferredcronenabled', 1);
    }

    /**
     * Check whether the current time is inside the configured processing window.
     *
     * @return bool
     */
    protected function is_within_processing_window() {
        $start = $this->parse_time_setting($this->get_config_value('deferredwindowstart', '01:00'), 60);
        $end = $this->parse_time_setting($this->get_config_value('deferredwindowend', '05:00'), 300);

        if ($start === $end) {
            return true;
        }

        $now = usergetdate(time());
        $current = ($now['hours'] * 60) + $now['minutes'];

        if ($start < $end) {
            return ($current >= $start && $current < $end);
        }

        return ($current >= $start || $current < $end);
    }

    /**
     * Parse a HH:MM setting as minutes since midnight.
     *
     * @param string $value The configured setting value.
     * @param int $fallback Fallback minute value.
     * @return int
     */
    protected function parse_time_setting($value, $fallback) {
        $value = trim((string)$value);
        if (preg_match('/^([01]?[0-9]|2[0-3]):([0-5][0-9])$/', $value, $matches)) {
            return ((int)$matches[1] * 60) + (int)$matches[2];
        }
        return $fallback;
    }

    /**
     * Get a plugin config value with a fallback.
     *
     * @param string $name Config name.
     * @param mixed $default Default value.
     * @return mixed
     */
    protected function get_config_value($name, $default) {
        $value = get_config(self::COMPONENT, $name);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return $value;
    }

    /**
     * Get pending records that are ready to process.
     *
     * @param int $maxperrun Maximum records for this run.
     * @param int $maxretries Maximum retries after failed AI calls.
     * @return array
     */
    protected function get_pending_records($maxperrun, $maxretries) {
        global $DB;

        $sql = "SELECT qas.id AS stepid,
                       qatt.id AS questionattemptid,
                       qatt.slot,
                       quiza.id AS quizattemptid,
                       quiza.userid,
                       quiza.quiz,
                       quiza.uniqueid,
                       status.value AS aistatus,
                       retries.value AS airetrycount,
                       nexttry.value AS ainextattempt,
                       processing.value AS aiprocessingtime
                  FROM {question_attempt_steps} qas
                  JOIN {question_attempts} qatt ON qatt.id = qas.questionattemptid
                  JOIN {question} q ON q.id = qatt.questionid
                  JOIN {qtype_essayautograde_options} opts ON opts.questionid = q.id
                  JOIN {quiz_attempts} quiza ON quiza.uniqueid = qatt.questionusageid
             LEFT JOIN {question_attempt_step_data} status
                    ON status.attemptstepid = qas.id AND status.name = '_aistatus'
             LEFT JOIN {question_attempt_step_data} retries
                    ON retries.attemptstepid = qas.id AND retries.name = '_airetrycount'
             LEFT JOIN {question_attempt_step_data} nexttry
                    ON nexttry.attemptstepid = qas.id AND nexttry.name = '_ainextattempt'
             LEFT JOIN {question_attempt_step_data} processing
                    ON processing.attemptstepid = qas.id AND processing.name = '_aiprocessingtime'
                 WHERE q.qtype = 'essayautograde'
                   AND opts.aidefergrading = 1
                   AND opts.aiassistant <> ''
                   AND opts.aipercent > 0
                   AND quiza.preview = 0
                   AND quiza.state = 'finished'
                   AND qas.state = 'needsgrading'
                   AND qas.sequencenumber = (
                       SELECT MAX(qas2.sequencenumber)
                         FROM {question_attempt_steps} qas2
                        WHERE qas2.questionattemptid = qas.questionattemptid
                   )
              ORDER BY qas.timecreated ASC";

        $limit = max(100, $maxperrun * 20);
        $records = $DB->get_records_sql($sql, [], 0, $limit);
        $pending = [];
        $now = time();

        foreach ($records as $record) {
            if (! $this->is_record_ready($record, $now, $maxretries)) {
                continue;
            }
            $pending[] = $record;
            if (count($pending) >= $maxperrun) {
                break;
            }
        }

        return $pending;
    }

    /**
     * Is this queued record ready for an AI grading attempt?
     *
     * @param \stdClass $record Queue record.
     * @param int $now Current timestamp.
     * @param int $maxretries Maximum retries after failed AI calls.
     * @return bool
     */
    protected function is_record_ready($record, $now, $maxretries) {
        $status = (string)($record->aistatus ?? '');
        $retries = (int)($record->airetrycount ?? 0);
        $nextattempt = (int)($record->ainextattempt ?? 0);
        $processingtime = (int)($record->aiprocessingtime ?? 0);

        if ($status === 'complete') {
            return false;
        }

        if ($status === 'error' && $retries > $maxretries) {
            return false;
        }

        if ($status === 'processing') {
            if ($processingtime && $processingtime > ($now - self::PROCESSING_TIMEOUT)) {
                return false;
            }
            if ($retries > $maxretries) {
                return false;
            }
        }

        if ($nextattempt && $nextattempt > $now) {
            return false;
        }

        return true;
    }

    /**
     * Process one queued question attempt.
     *
     * @param \stdClass $record Queue record.
     */
    protected function process_record($record) {
        global $DB;

        $this->upsert_step_data($record->stepid, '_aistatus', 'processing');
        $this->upsert_step_data($record->stepid, '_aiprocessingtime', time());

        $attemptobj = \mod_quiz\quiz_attempt::create((int)$record->quizattemptid);
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $qa = $quba->get_question_attempt((int)$record->slot);

        if ((string)$qa->get_state() !== 'needsgrading') {
            return;
        }

        $question = $qa->get_question();
        if (! method_exists($question, 'should_defer_ai_grading') || ! $question->should_defer_ai_grading()) {
            return;
        }

        $step = $qa->get_last_step();
        $answerstep = $qa->get_last_step_with_qt_var('answer');
        $question->apply_attempt_state($step);
        $response = ($answerstep ? $answerstep->get_qt_data() : $qa->get_last_qt_data([]));
        $answertext = \question_utils::to_plain_text(
            ($response['answer'] ?? ''),
            ($response['answerformat'] ?? FORMAT_HTML),
            ['para' => false]
        );

        $ai = $question->get_ai_feedback($answertext, false);
        $this->validate_ai_response($ai);

        $question->ai = $ai;
        $question->update_current_response($response, null, false);
        $fraction = (float)$question->get_current_response('autofraction');
        $mark = $fraction * $qa->get_max_mark();

        $quba->manual_grade((int)$record->slot, $this->format_manual_comment($ai), $mark, FORMAT_HTML);
        \question_engine::save_questions_usage_by_activity($quba);

        $attempt = $attemptobj->get_attempt();
        $attempt->sumgrades = $quba->get_total_mark();
        $attempt->timemodified = time();
        $DB->update_record('quiz_attempts', $attempt);
        $attemptobj->get_quizobj()->get_grade_calculator()->recompute_final_grade((int)$record->userid);

        $gradedstepid = $this->get_latest_step_id((int)$record->questionattemptid);
        $this->store_ai_result($gradedstepid, $ai, $fraction, $mark);
        if ((int)$record->stepid !== $gradedstepid) {
            $this->upsert_step_data($record->stepid, '_aistatus', 'complete');
        }
    }

    /**
     * Validate the AI response has the grade shape expected by the question type.
     *
     * @param mixed $ai AI response object.
     */
    protected function validate_ai_response($ai) {
        if (! is_object($ai) || ! empty($ai->error) ||
                ! isset($ai->grade) || ! is_numeric($ai->grade) ||
                ! isset($ai->grademax) || ! is_numeric($ai->grademax) ||
                (float)$ai->grademax <= 0) {
            throw new \moodle_exception('aideferredinvalidresponse', self::COMPONENT);
        }
    }

    /**
     * Build the manual grading comment stored with the AI grade.
     *
     * @param \stdClass $ai AI response object.
     * @return string
     */
    protected function format_manual_comment($ai) {
        $comment = \html_writer::tag('p', \html_writer::tag(
            'strong',
            get_string('aideferredmanualcomment', self::COMPONENT)
        ));

        $comment .= \html_writer::tag(
            'p',
            'AI grade: '.s($ai->grade).' / '.s($ai->grademax)
        );

        if (! empty($ai->feedback)) {
            $comment .= format_text(
                $ai->feedback,
                ($ai->feedbackformat ?? FORMAT_PLAIN),
                (object)['para' => true]
            );
        }

        return $comment;
    }

    /**
     * Store the successful AI result as question-attempt step data.
     *
     * @param int $stepid Attempt step id.
     * @param \stdClass $ai AI response object.
     * @param float $fraction Final computed question fraction.
     * @param float $mark Final computed question mark.
     */
    protected function store_ai_result($stepid, $ai, $fraction, $mark) {
        $this->upsert_step_data($stepid, '_aistatus', 'complete');
        $this->upsert_step_data($stepid, '_aigrade', $ai->grade);
        $this->upsert_step_data($stepid, '_aigrademax', $ai->grademax);
        $this->upsert_step_data($stepid, '_aifeedback', ($ai->feedback ?? ''));
        $this->upsert_step_data($stepid, '_aifeedbackformat', ($ai->feedbackformat ?? FORMAT_PLAIN));
        $this->upsert_step_data($stepid, '_aifraction', $fraction);
        $this->upsert_step_data($stepid, '_aimark', $mark);
        $this->upsert_step_data($stepid, '_aiprocessedtime', time());
    }

    /**
     * Mark a queued response as failed and schedule the next retry.
     *
     * @param \stdClass $record Queue record.
     * @param \Throwable $exception Error from processing.
     * @param int $retrydelay Delay before retrying.
     * @param int $maxretries Maximum retry count.
     */
    protected function mark_error($record, \Throwable $exception, $retrydelay, $maxretries) {
        $retries = ((int)$this->get_step_data($record->stepid, '_airetrycount')) + 1;
        $nextattempt = ($retries > $maxretries ? 0 : time() + $retrydelay);

        $this->upsert_step_data($record->stepid, '_aistatus', 'error');
        $this->upsert_step_data($record->stepid, '_aierror', $exception->getMessage());
        $this->upsert_step_data($record->stepid, '_airetrycount', $retries);
        $this->upsert_step_data($record->stepid, '_ainextattempt', $nextattempt);
    }

    /**
     * Get the latest step id for a question attempt.
     *
     * @param int $questionattemptid Question attempt id.
     * @return int
     */
    protected function get_latest_step_id($questionattemptid) {
        global $DB;

        $sql = "SELECT qas.id
                  FROM {question_attempt_steps} qas
                 WHERE qas.questionattemptid = :questionattemptid
              ORDER BY qas.sequencenumber DESC";

        $records = $DB->get_records_sql($sql, ['questionattemptid' => $questionattemptid], 0, 1);
        if (! $record = reset($records)) {
            throw new \moodle_exception('invalidrecord', 'error');
        }

        return (int)$record->id;
    }

    /**
     * Get one step data value.
     *
     * @param int $stepid Attempt step id.
     * @param string $name Step data name.
     * @return string
     */
    protected function get_step_data($stepid, $name) {
        global $DB;

        $params = ['attemptstepid' => $stepid, 'name' => $name];
        $value = $DB->get_field('question_attempt_step_data', 'value', $params);
        return ($value === false ? '' : (string)$value);
    }

    /**
     * Insert or update one step data value.
     *
     * @param int $stepid Attempt step id.
     * @param string $name Step data name.
     * @param mixed $value Step data value.
     */
    protected function upsert_step_data($stepid, $name, $value) {
        global $DB;

        $params = ['attemptstepid' => $stepid, 'name' => $name];
        $value = (string)$value;

        if ($record = $DB->get_record('question_attempt_step_data', $params, 'id', IGNORE_MISSING)) {
            $DB->set_field('question_attempt_step_data', 'value', $value, ['id' => $record->id]);
            return;
        }

        $record = (object)[
            'attemptstepid' => $stepid,
            'name' => $name,
            'value' => $value,
        ];
        $DB->insert_record('question_attempt_step_data', $record);
    }
}
