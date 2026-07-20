# Teacher And Admin Notes: AI Grading For Essay Auto-grade

These notes describe the tested setup for letting teachers enable AI grading on `Essay (auto-grade)` questions while keeping student quiz submission responsive.

## What Teachers Can Do

Teachers can create or edit an `Essay (auto-grade)` question and enable AI grading from the normal Moodle question form.

Use these settings for a full AI-grade question:

- `Enable automatic grading`: `Yes`
- `AI assistant`: `OpenAI API provider`
- `AI grade`: `100%`
- `Defer AI grading to cron`: `Yes`
- `Type of countable items`: `None`, unless you also want word-count guardrails
- `Expected number of items`: `0`, unless you also want word-count guardrails

The `AI prompt` / `Grader information` field should tell the local model to return strict JSON.

Recommended prompt pattern:

```text
Grade the student's answer using only the rubric below.
Return exactly one minified JSON object and nothing else.
Use this schema only:
{"grade":number,"grademax":100,"feedback":{"strengths":"max 8 words","missing":"max 8 words","next_step":"max 8 words"}}

Question: {{questiontext}}
Student answer: {{answertext}}
Rubric:
- ...
```

Keep feedback strings short. Local models are more reliable when the requested JSON is compact.

## What Students See

When `Defer AI grading to cron` is enabled:

- The student can submit the quiz without waiting for LM Studio.
- The essay question is left in Moodle's normal `Requires grading` state.
- The review page shows: `AI grading is queued for scheduled processing.`
- The quiz grade is `Not yet graded` until cron processes the attempt.

## What Cron Does

The scheduled task is:

```text
\qtype_essayautograde\task\process_deferred_ai_grading
```

It wakes every 10 minutes, but only processes attempts inside the configured window.

Default processing settings:

- Enabled: `Yes`
- Window start: `01:00`
- Window end: `05:00`
- Maximum responses per run: `25`
- Maximum retries: `3`
- Retry delay: `900` seconds

These settings are in the `Essay (auto-grade)` question type settings page.

## LM Studio Setup

Configure Moodle's existing OpenAI-compatible provider. No custom AI provider fork is required.

LM Studio:

- Start the local server on port `1234`.
- Allow Docker/Moodle to reach it. In LM Studio, bind to `0.0.0.0` or enable local-network serving.
- Load the exact model you want Moodle to use.

Moodle AI provider:

- Provider: `aiprovider_openai`
- Endpoint: `http://host.docker.internal:1234/v1/chat/completions`
- Model: exact model id from LM Studio, for example `openai/gpt-oss-20b`
- API key: any placeholder value if LM Studio does not enforce one
- Enable the `generate_text` action
- Extra model params:

```json
{"temperature":0,"max_tokens":160}
```

If Docker cannot reach `host.docker.internal`, use the host machine's LAN IP in the endpoint instead.

## Gradebook Behavior

The deferred task uses Moodle's normal question engine and manual grading API.

Tested behavior:

- The AI grade becomes a normal question grade.
- Quiz `sumgrades` is updated.
- Moodle's quiz grade calculator recomputes the gradebook grade.
- Teachers can still manually override the grade afterward.
- If a teacher manually grades before cron runs, the latest step is no longer `needsgrading`, so cron should skip it.

End-to-end test evidence from this stack:

- Student attempt queued as `needsgrading`.
- Cron processed the attempt through LM Studio.
- AI returned `85/100`.
- Question fraction became `0.85`.
- Quiz attempt `sumgrades` became `0.85000`.
- Gradebook final grade became `8.50000` on a 10-point quiz scale.

## Important Cautions

- AI grading quality depends on the loaded local model and prompt quality.
- Keep rule-based checks available when you need deterministic vocabulary or minimum-writing guardrails.
- Do not use long free-form feedback prompts if you need strict JSON; local models can drift.
- Run one sample student attempt after changing models, endpoint settings, or prompt style.
- Use the deferred cron option for classroom quizzes so students are not blocked by slow local inference.

## Troubleshooting

Check LM Studio from the host:

```bash
curl -sS http://127.0.0.1:1234/v1/models
```

Check LM Studio from Moodle Docker:

```bash
docker-compose exec -T moodle curl -sS http://host.docker.internal:1234/v1/models
```

Check the scheduled task:

```bash
docker-compose exec -T moodle php admin/cli/scheduled_task.php --list | grep essayautograde
```

Run the scheduled task manually:

```bash
docker-compose exec -T moodle php admin/cli/scheduled_task.php --execute='\\qtype_essayautograde\\task\\process_deferred_ai_grading'
```

If the task says it is outside the processing window, that is expected outside `01:00-05:00` unless the admin changes the window.

## Related Files

- `DEFERRED_AI_GRADING.md`: technical overview of the deferred cron design.
- `EDGE_TEST_FINDINGS.md`: detailed test results and fixed defects from the edge-test pass.
