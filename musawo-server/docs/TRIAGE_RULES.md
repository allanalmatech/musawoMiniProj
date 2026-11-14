# Musawo triage rules

This document describes the rule-based triage engine (`includes/triage.php`) and the default rules seeded by `database/seed.sql`. The rules live in the database (`triage_categories`, `triage_questions`, `triage_rules`) and the thresholds live in `settings`, so they can be changed without touching code.

> **Clinical review required.** These defaults were written to be medically conservative (when in doubt, score higher), but they were not written or validated by a clinician. Before Musawo is used with real patients, the questions, scores and floors must be reviewed and signed off by qualified medical staff. Musawo routes people to care. It does not diagnose, and it never tells a student that they do not need care.

## How a case is scored

1. **Base score.** Every category has one `base` rule. Its score is the starting point.
2. **Red flags.** Each yes/no question has one `red_flag` rule. If the student's answer equals the rule's `trigger_answer` (YES for every default rule), the rule fires and its score is added.
3. **Cap.** The total is capped at 100.
4. **Severity from the score.**

   | Score | Severity | Setting |
   |---|---|---|
   | 80 to 100 | `critical` | `triage_critical_min_score` = 80 |
   | 50 to 79 | `urgent` | `triage_urgent_min_score` = 50 |
   | 25 to 49 | `moderate` | `triage_moderate_min_score` = 25 |
   | 0 to 24 | `low` | |

5. **Severity floor.** A fired rule can carry `min_severity`. The final severity is the higher of the score-based severity and the highest floor among fired rules. This guarantees that a single life-threatening sign (for example "not breathing normally") makes the case `critical` no matter what the other answers were.
6. **Required service.** The category's default service is used, unless a fired rule has a `service_override_id`. If several fired rules have overrides, the one with the highest score wins. Routing falls back to `general` when no candidate facility offers the required service.
7. **Explanation.** `triage_explanation` (JSON) stores the base rule, every rule that fired (question, score, floor), the total, the thresholds used and the final severity, so every decision can be explained to a doctor or an auditor.

All active questions of the chosen category must be answered. The free-text description never changes the rule-based result. If AI triage is enabled, its suggestion is stored separately in `ai_suggestion` and is advisory only.

## Design principles

- **Conservative bases.** Categories that are dangerous by nature (breathing, chest pain, unconsciousness, bleeding, seizure, poisoning) start at `urgent` even if every answer is NO.
- **Floors over arithmetic.** Life-threatening signs set a `critical` floor instead of relying on scores adding up.
- **No downgrades.** No rule has a negative score. Answers can only raise severity.
- **Short and plain.** Three to five questions per category, written so a frightened bystander can answer in seconds.
- **Low is still routed.** A `low` case is still sent to a facility and a clinician. Severity only affects escalation speed, hospital preference and the call buttons shown to the student.

## Default rules by category

### 1. Injury / Trauma (`injury_trauma`)

Default service: **trauma**. Base score: **30**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Is there heavy bleeding that will not stop? | +40 | critical | - |
| 2 | Did they pass out, or are they confused or very drowsy? | +40 | critical | - |
| 3 | Did they hit their head or injure their neck or back? | +25 | urgent | - |
| 4 | Does a bone look broken or a limb look out of shape? | +20 | urgent | - |
| 5 | Are they unable to walk or to move the injured part? | +15 | - | - |

### 2. Breathing Difficulty (`breathing_difficulty`)

Default service: **general**. Base score: **50**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Are they too breathless to speak a full sentence? | +35 | critical | - |
| 2 | Are their lips or face turning blue or grey? | +40 | critical | - |
| 3 | Are they choking on something? | +40 | critical | - |
| 4 | Do they have asthma and the inhaler is not helping? | +20 | urgent | - |
| 5 | Did the breathing problem start suddenly? | +15 | - | - |

### 3. Chest Pain (`chest_pain`)

Default service: **general**. Base score: **50**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Is the pain spreading to the arm, jaw, neck or back? | +30 | critical | - |
| 2 | Are they sweating, feeling sick or short of breath? | +30 | critical | - |
| 3 | Have they fainted or do they feel about to faint? | +30 | critical | - |
| 4 | Has the pain lasted more than 10 minutes? | +15 | urgent | - |
| 5 | Did the pain start after a blow or injury to the chest? | +15 | urgent | trauma |

### 4. Unconscious / Fainting (`unconscious_fainting`)

Default service: **general**. Base score: **60**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Are they still unresponsive (cannot be woken)? | +40 | critical | - |
| 2 | Are they not breathing, or breathing abnormally? | +40 | critical | - |
| 3 | If awake, are they still confused or very drowsy? | +25 | critical | - |
| 4 | Was there shaking or jerking of the body? | +20 | - | - |
| 5 | Did they hit their head when they fell? | +15 | - | - |

### 5. Severe Bleeding (`severe_bleeding`)

Default service: **trauma**. Base score: **55**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Is blood spurting or soaking through cloths? | +35 | critical | - |
| 2 | Is it still bleeding after 10 minutes of firm pressure? | +30 | critical | - |
| 3 | Are they pale, cold, dizzy or faint? | +30 | critical | - |
| 4 | Is the wound deep, or is an object stuck in it? | +15 | - | - |

### 6. Seizure / Fits (`seizure`)

Default service: **general**. Base score: **55**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Are they still fitting now, or did it last more than 5 minutes? | +40 | critical | - |
| 2 | Have they had more than one fit without waking up in between? | +35 | critical | - |
| 3 | After the fit, are they not waking up or not breathing normally? | +40 | critical | - |
| 4 | Is this their first ever fit? | +15 | - | - |
| 5 | Did they hit their head or get injured during the fit? | +15 | - | - |

### 7. Poisoning / Overdose (`poisoning_overdose`)

Default service: **general**. Base score: **55**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Are they very drowsy, hard to wake or unconscious? | +40 | critical | - |
| 2 | Are they having trouble breathing? | +40 | critical | - |
| 3 | Was it a pesticide, paraffin, bleach, acid or another chemical? | +30 | critical | - |
| 4 | Was it taken on purpose? | +25 | urgent | - |
| 5 | Are they vomiting repeatedly or having fits? | +20 | - | - |

### 8. Allergic Reaction (`allergic_reaction`)

Default service: **general**. Base score: **35**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Is there swelling of the lips, tongue, face or throat? | +45 | critical | - |
| 2 | Are they wheezing or finding it hard to breathe? | +45 | critical | - |
| 3 | Are they dizzy, faint or collapsed? | +45 | critical | - |
| 4 | Have they had a severe allergic reaction before? | +15 | urgent | - |
| 5 | Is a rash spreading quickly over the body? | +15 | - | - |

### 9. Pregnancy-related (`pregnancy_related`)

Default service: **maternity**. Base score: **45**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Is there heavy bleeding from the vagina? | +40 | critical | - |
| 2 | Are there fits, a severe headache or blurred vision? | +40 | critical | - |
| 3 | Is there severe pain in the abdomen? | +25 | urgent | - |
| 4 | Have the waters broken, or are there strong regular contractions? | +25 | urgent | - |
| 5 | Has the baby stopped moving or is moving much less? | +20 | urgent | - |

### 10. Mental Health Crisis (`mental_health_crisis`)

Default service: **mental_health**. Base score: **40**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Have they already hurt themselves or taken something harmful? | +45 | critical | general |
| 2 | Do they have a plan or the means to end their life right now? | +40 | critical | - |
| 3 | Are they thinking about ending their life or hurting themselves? | +30 | urgent | - |
| 4 | Are they a danger to other people right now? | +30 | urgent | - |
| 5 | Are they very confused, agitated, or seeing or hearing things? | +20 | urgent | - |

### 11. Fever / Illness (`fever_illness`)

Default service: **general**. Base score: **15**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Are they confused, very drowsy or hard to wake? | +65 | critical | - |
| 2 | Is there a stiff neck, severe headache, or does light hurt the eyes? | +45 | urgent | - |
| 3 | Are they finding it hard to breathe? | +40 | urgent | - |
| 4 | Are they vomiting everything or unable to drink? | +25 | moderate | - |
| 5 | Has the fever lasted more than 3 days or is it very high? | +15 | moderate | - |

### 12. Other Emergency (`other`)

Default service: **general**. Base score: **20**.

| # | Red-flag question (fires on YES) | Score | Severity floor | Service override |
|---|---|---|---|---|
| 1 | Do you think their life is in danger right now? | +60 | critical | - |
| 2 | Are they in severe pain? | +30 | urgent | - |
| 3 | Is the problem getting worse quickly? | +25 | moderate | - |
| 4 | Are they unable to stand or walk? | +20 | moderate | - |

## Worked examples

| Case | Calculation | Result |
|---|---|---|
| Injury, all answers NO | base 30 | `moderate`, trauma |
| Injury, bone looks broken + cannot move it | 30 + 20 + 15 = 65, floor `urgent` | `urgent`, trauma |
| Injury, hit head only | 30 + 25 = 55, floor `urgent` | `urgent`, trauma |
| Breathing difficulty, all answers NO | base 50 | `urgent`, general |
| Breathing difficulty, cannot speak a sentence | 50 + 35 = 85 | `critical`, general |
| Chest pain after a blow to the chest, nothing else | 50 + 15 = 65, service override | `urgent`, trauma |
| Allergic reaction, spreading rash only | 35 + 15 = 50 | `urgent`, general |
| Allergic reaction, lip swelling | 35 + 45 = 80, floor `critical` | `critical`, general |
| Mental health crisis, thoughts of self-harm | 40 + 30 = 70, floor `urgent` | `urgent`, mental health |
| Mental health crisis, has already taken something | 40 + 45 = 85, floor `critical`, service override | `critical`, general |
| Fever, all answers NO | base 15 | `low`, general |
| Fever for more than 3 days | 15 + 15 = 30, floor `moderate` | `moderate`, general |
| Fever with stiff neck | 15 + 45 = 60, floor `urgent` | `urgent`, general |
| Fever with confusion | 15 + 65 = 80, floor `critical` | `critical`, general |
| Other, "life is in danger" | 20 + 60 = 80, floor `critical` | `critical`, general |

## Changing the rules

- Edit a score or floor: update the row in `triage_rules`.
- Add a question: insert into `triage_questions`, then insert a matching `red_flag` row in `triage_rules`. Keep three to five active questions per category.
- Retire a question: set `is_active = 0` on the question and its rule. Do not delete it, because old cases reference it in `case_answers`.
- Change thresholds: edit the three `triage_*_min_score` settings (Dashboard, Settings).
- Every change should be reviewed by a clinician and recorded in `docs/DECISIONS.md`.
