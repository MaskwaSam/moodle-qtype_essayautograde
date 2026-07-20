# Deferred AI grading fork

This branch extends Gordon Bateson's Moodle `qtype_essayautograde` plugin with
optional deferred AI grading. It is based on upstream commit
`8e3a018436083649990f0989fba66a4673ace9a9` from
<https://github.com/gbateson/moodle-qtype_essayautograde>.

The deferred grading work adds:

- a scheduled task that processes essays queued for AI grading;
- administrator settings for an OpenAI-compatible endpoint and model;
- per-question controls for enabling deferred AI grading;
- teacher-facing setup and operational documentation; and
- importable expert-example question XML.

See `DEFERRED_AI_GRADING.md` for the technical design and
`TEACHER_AI_GRADING_NOTES.md` for teacher setup guidance.

## Credits and license

The original plugin was implemented by Gordon Bateson and incorporates earlier
work and contributions credited in `readme.txt` and the source headers. The
deferred AI grading additions are maintained by MaskwaSam.

The plugin and these additions are distributed under the GNU General Public
License, version 3 or later. The full GPL version 3 text is included in
`COPYING`. No upstream copyright or license notices have been removed.
