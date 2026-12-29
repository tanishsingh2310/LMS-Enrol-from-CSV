# Enrol from CSV

Enrol from CSV is a lightweight LMS enrolment plugin designed
to simplify bulk student enrolment using CSV files, with
integrated batch and division management.

## Features

- Direct access from the course Participants page.
- Built-in downloadable CSV template.
- Simple CSV filling instructions.
- Bulk student enrolment.
- Automatic lowercase enrollment number conversion.
- Automatic student account identification.
- Automatic batch and division creation.
- Assignment to existing batches and divisions.
- Optional batch and division fields.
- Multiple batch assignments with confirmation.
- Single division assignment per student per course.
- Duplicate enrolment prevention.
- Consolidated row-wise error reporting.
- Import preview and confirmation.
- Preservation of existing student records.
- Responsive and user-friendly interface.
- No core file modifications.

## Installation

1. Download the latest release ZIP package.
2. Log in to the LMS as an administrator.
3. Navigate to Site administration > Plugins > Install plugins.
4. Upload the plugin ZIP package.
5. Complete the installation or upgrade.
6. Enable Enrol from CSV globally.
7. Purge all caches.

## Usage

1. Open the desired course.
2. Navigate to the Participants page.
3. Click Enrol from CSV.
4. Download the CSV template.
5. Fill in the required student details.
6. Upload the completed CSV file.
7. Review the import preview.
8. Confirm the import.

## CSV Format

| enrollmentno. | batch | div |
|---------------|-------|-----|
| 24BT04169 | B1 | A |
| 24BT04170 | B2 | A |
| 24BT04171 | | B |
| 24BT04172 | B3 | |
| 24BT04173 | | |

The enrollment number corresponds to the student's LMS username.

Batch and Division are optional fields.

Uppercase enrollment numbers are automatically converted
to lowercase during processing.

## Batch and Division Management

- Existing batches and divisions are automatically identified.
- Missing batches and divisions are created upon confirmation.
- Students can be assigned to multiple batches.
- Each student can belong to only one division per course.
- Blank fields preserve existing assignments.
- Duplicate batch and division creation is prevented.

## Error Handling

The plugin displays consolidated validation errors containing:

- CSV row number.
- Student enrollment number.
- Description of the error.

The import is blocked until all validation errors are resolved.

## Integration

The plugin integrates with:

- Manual Enrolments
- Div / Batch v1.5.0 or later

The existing system role with the shortname `students`
is used for student enrolment.

## Technical Details

| Property | Value |
|----------|-------|
| Plugin name | Enrol from CSV |
| Component | enrol_csvstudents |
| Version | 1.1.0 |
| Plugin type | Enrolment |
| Backend | PHP |
| Frontend | HTML, CSS |
| File format | CSV |
| Maximum data rows | 1,000 per upload |
| Custom database tables | None |

## Security

The plugin uses native enrolment APIs, permission validation,
session verification, CSV validation and database transactions.

Existing enrolments, grades and submissions are preserved.

## License

GNU General Public License v3.0 or later.