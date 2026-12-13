# Essay AutoGrade on Moodle 5.3

Local word-count scoring awarded 5/10 and 10/10 as expected. The highest grade persisted in the gradebook.

## Tested package

The audit used `qtype_essayautograde 2026090900` on Moodle 5.3.2, PHP 8.3 and PostgreSQL 17 in isolated courses with synthetic accounts. The repository’s `deferred-ai-grading` branch at `659071f` reports `2026052400`. The runtime results apply to the newer audited package.

## Findings

- 38 of 38 bundled PHPUnit cases passed. The suite recorded 303 assertions.
- Seven deferred-task cases and seven response-handling cases passed with controlled fixtures. Coverage includes retry behaviour, grading once and preserving teacher overrides.
- A learner submitted a five-word answer and then a ten-word answer to a ten-word target. Moodle displayed 50 percent and 100 percent. The gradebook kept the higher mark.
- The browser exercise used local grading with no AI provider calls. It does not establish live provider integration.

## Reproduction check

Create a synthetic quiz using deferred feedback and the plain-text response format. Set a ten-word target worth ten marks, disable AI grading, submit separate five- and ten-word attempts, and compare the review page with the gradebook.

## Acceptance checklist

- [ ] Compare the maintained source with the audited package and preserve local changes before building an update.
- [ ] Retest short answers, attachments and manual review using artificial responses.
- [ ] Exercise the approved provider in a separate synthetic-only environment and verify retry limits, duplicate delivery and teacher overrides.
- [ ] Restore the quiz and compare the saved rubric, response history and grades.
- [ ] Record the tested release number and repeat these checks against its packaged ZIP.
