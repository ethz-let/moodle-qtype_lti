# External question type (ETH) for Moodle

`qtype_lti` is a Moodle question type that brings questions and tasks from external tools into a Moodle quiz.
It connects to the tool through the LTI (Learning Tools Interoperability) standard.

Moodle's own *External tool* activity adds a tool to a course page. This plugin adds a tool as a **question**, so it can
sit in the question bank, be used in a quiz next to other question types, and count towards the quiz grade.

## How it works

1. A teacher creates an *External question type (ETH)* question and selects a tool or enters its URL.
2. A student opens the quiz, and the tool is launched inside the question.
3. The student works in the external tool.
4. The tool sends a score back to Moodle.
5. When the attempt is graded, Moodle uses that score as the result of the question.

## Features

- Use external tools as questions in Moodle quizzes.
- Receive grades from the tool for each quiz attempt.
- Configure tools once for the whole site, for a single course, or directly in a question.
- Select content from tools that support content selection.
- Choose how the tool is displayed: embedded, in a new window or in the existing window.
- Send custom parameters to the tool.
- Control whether the user's name and email address are shared with the tool.
- Back up, restore and duplicate questions, and import and export them as Moodle XML.
- English and German language packs.

## Requirements

- Moodle 4.0 or later. Use the branch that matches your Moodle version.
- An external tool that supports LTI 1.0/1.1 or LTI 2.0. LTI 1.3 is not supported.
- To receive grades, the external tool must be able to reach your Moodle site.

| Moodle version | Branch |
|---|---|
| 4.1 | `MOODLE_401_STABLE` |
| 4.2 | `MOODLE_402_STABLE` |
| 4.3 | `MOODLE_403_STABLE` |
| 4.4 | `MOODLE_404_STABLE` |
| 4.5 | `MOODLE_405_STABLE` |
| 5.0 | `MOODLE_500_STABLE` |
| 5.1 | `MOODLE_501_STABLE` |
| 5.2 | `MOODLE_502_STABLE` |
| 5.3 | `MOODLE_503_STABLE` |

## Installation

Run the command for your version from the Moodle root directory, replacing the branch name if needed.

Moodle 5.1 and later:

```bash
git clone -b MOODLE_503_STABLE https://github.com/ethz-let/moodle-qtype_lti.git public/question/type/lti
```

Moodle 5.0 and earlier:

```bash
git clone -b MOODLE_405_STABLE https://github.com/ethz-let/moodle-qtype_lti.git question/type/lti
```

Then log in as an administrator and open *Site administration > Notifications*, or run:

```bash
php admin/cli/upgrade.php
```

## Configuration

Go to *Site administration > Plugins > Question types > External question type (ETH)*.

- **Tools:** add the external tools that teachers can use, with their URL, consumer key and shared secret.
- **Tool URL when restoring:** optionally remove the tool URL from questions when a course is restored.
- **Unlocking the tool URL:** the URL of an existing question is locked. This setting lets teachers unlock and change it.

## Creating a question

1. Open the question bank or a quiz and add a question of the type *External question type (ETH)*.
2. Enter a title and the maximum points.
3. Select a configured tool, or enter the tool URL.
4. If needed, open the advanced options to set the launch container, consumer key, shared secret or custom parameters.
5. Save the question and preview it to check that the tool opens.

## Grading

The tool returns a score between 0 and 1, which Moodle multiplies by the points of the question. The latest score is stored
for each quiz attempt.

If a tool sends a new score after the attempt was graded, regrade the quiz to apply it. A regrade uses the score stored in
Moodle; if none is stored for an attempt, the question is graded with 0.

## Web services

The plugin provides web service functions that external systems can use. They include:

| Function | Purpose | Required capability |
|---|---|---|
| `qtype_lti_regrade_lti_questions` | Regrade the attempts of a quiz | `mod/quiz:regrade` |
| `qtype_lti_course_backup_by_id` | Create a course backup and return its download link | `moodle/backup:backupcourse` |

The calling user also needs access to the course.

## Privacy

Launching a tool sends data to an external system. Depending on the configuration, this can include the user's ID, username,
name, email address and role, and details of the course. The plugin stores the grades it receives from the tool. Check that
your use of each tool complies with your privacy rules.

## Support

Report problems and suggestions in the [issue tracker](https://github.com/ethz-let/moodle-qtype_lti/issues). Do not post
security problems there; contact the maintainers privately instead.

## Credits and licence

Developed by Nexterday, ETH Zurich. Parts of the code are based on Moodle's External tool activity (`mod_lti`); the original
authors are named in the source files.

Licensed under the [GNU General Public License v3 or later](https://www.gnu.org/licenses/gpl-3.0.html). Use at your own risk.
