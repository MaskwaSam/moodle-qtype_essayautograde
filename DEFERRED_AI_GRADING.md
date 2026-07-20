# Deferred AI grading for Essay (auto-grade)

This fork adds a per-question option, **Defer AI grading to cron**, for Moodle `qtype_essayautograde`.

For teacher-facing setup notes, see `TEACHER_AI_GRADING_NOTES.md`. For the edge-test report and fixed defects, see `EDGE_TEST_FINDINGS.md`.

## What changed

- A new option field, `aidefergrading`, is stored in `qtype_essayautograde_options`.
- When a question has automatic grading enabled, an AI assistant selected, a non-zero AI grade percentage, and `aidefergrading = 1`, student submission no longer waits for the AI provider.
- The question attempt is left in Moodle's normal `needsgrading` state.
- A scheduled task, `\qtype_essayautograde\task\process_deferred_ai_grading`, later loads the quiz attempt through Moodle's question engine, calls the configured AI provider, manually grades the question with the AI-generated mark and feedback, updates the quiz attempt sum grade, and asks Moodle's quiz grade calculator to recompute the final grade.

## Default schedule

The scheduled task is registered to wake every 10 minutes, but plugin settings restrict real processing to the configured window.

Default settings:

- Enabled: yes
- Processing window start: `01:00`
- Processing window end: `05:00`
- Maximum responses per run: `25`
- Maximum retries: `3`
- Retry delay: `900` seconds

These settings are available in the Essay (auto-grade) question type settings page.

## LM Studio / ChatOSS path

No Moodle AI provider fork is required. Configure Moodle's existing OpenAI-compatible provider (`aiprovider_openai`) to point at LM Studio, for example:

- Endpoint: `http://host.docker.internal:1234/v1/chat/completions`
- Model: the exact ChatOSS model name loaded in LM Studio
- API key: any placeholder value if LM Studio does not enforce one

For a full AI grade question, set:

- AI assistant: the OpenAI-compatible provider configured for LM Studio / ChatOSS
- AI grade: `100`
- Defer AI grading to cron: `Yes`
- Prompt/grader info: require strict JSON, for example:

```json
{"grade": number, "grademax": 100, "feedback": {"strengths": "...", "missing": "...", "next_step": "..."}}
```

The task expects the AI response to decode as JSON with numeric `grade` and `grademax`. Object feedback is converted to HTML list feedback by the existing question code.

## Operational notes

- While queued, the attempt remains in `needsgrading`, so students are not blocked by a slow or unavailable local AI model.
- The task uses a Moodle lock so only one worker processes the queue at a time.
- Failed AI calls are marked on the attempt step as `_aistatus = error`, `_aierror`, `_airetrycount`, and `_ainextattempt`.
- Successful AI grading stores `_aistatus = complete`, `_aigrade`, `_aigrademax`, `_aifeedback`, and `_aifeedbackformat` on the final manual grading step.
- Rule-based word count, phrase checks, and common-error penalties still run when the AI grade is applied.
