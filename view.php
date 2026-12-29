<?php
defined('MOODLE_INTERNAL') || die();
$templateurl = new moodle_url($base, ['action' => 'template']);
$namesurl = new moodle_url('/enrol/batches/index.php', ['id' => $id]);
?>
<div class="ecsv-page">
    <div class="ecsv-top">
        <h2><?=s($title)?></h2>
        <a href="<?=s($back->out(false))?>">Back to Participants</a>
    </div>
    <?php if ($issues || $message !== '') { ?>
        <section class="ecsv-alert" role="alert" aria-labelledby="ecsv-report">
            <h3 id="ecsv-report"><?=$uncertain ? 'Check the import result' : 'No changes saved'?></h3>
            <?php if ($message !== '') { ?><p><?=s($message)?></p><?php } ?>
            <?php if ($issues) { ?>
            <p><?=count($issues)?> <?=count($issues) === 1 ? 'issue needs' : 'issues need'?> attention. Correct the file and preview it again. The header is row 1.</p>
            <div class="ecsv-scroll" tabindex="0" aria-label="Import errors">
                <table class="ecsv-table">
                    <thead><tr><th scope="col">Row(s)</th><th scope="col">Enrollment No.</th><th scope="col">Problem and correction</th></tr></thead>
                    <tbody>
                    <?php foreach ($issues as $problem) { ?>
                        <tr><td><?=s((string)$problem[0])?></td><td><?=s($problem[1] === '' ? '—' : $problem[1])?></td><td><?=s($problem[2])?></td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php } ?>
        </section>
    <?php } ?>
    <?php if (!$preview) { ?>
    <section class="ecsv-card" aria-labelledby="ecsv-help">
        <h3 id="ecsv-help">How to fill in the CSV</h3>
        <ul class="ecsv-instructions">
            <li>Download the CSV template and keep the column headings unchanged.</li>
            <li>Enter the correct enrollment number. Uppercase and lowercase are both accepted. Keep any leading zeros.</li>
            <li>Batch and Division are optional. Leave them blank if no change is needed.</li>
            <li>Enter the required batch and division names. New names will be created automatically. Check spellings to avoid creating unintended batches or divisions.</li>
            <li>For multiple batches, repeat the enrollment number on separate rows with the respective batch names.</li>
            <li>A student can belong to only one division in a course. Remove any previous division assignment before assigning a different one.</li>
            <li>Save the file in CSV format (up to 1,000 rows). Put names containing commas in double quotes.</li>
            <li>Review the enrolments and new batches or divisions before confirming. Correct any listed errors and upload again.</li>
        </ul>
        <?php if ($catalog['grouperror'] !== '') { ?>
            <div class="ecsv-note"><?=s($catalog['grouperror'])?></div>
        <?php } else { ?>
            <details class="ecsv-names">
                <summary>View batch and division names in this course</summary>
                <?php foreach (['batch' => 'Batches', 'div' => 'Divisions'] as $key => $label) { ?>
                    <div class="ecsv-name-list"><strong><?=$label?></strong>
                    <?php if (!$catalog[$key]) { ?> <span>None created yet</span><?php } ?>
                    <?php foreach ($catalog[$key] as $name) { ?><span class="ecsv-tag"><?=s($name)?></span><?php } ?></div>
                <?php } ?>
                <a href="<?=s($namesurl->out(false))?>">Manage Div / Batch</a>
            </details>
        <?php } ?>
    </section>
    <div class="ecsv-tools">
        <section class="ecsv-card" aria-labelledby="ecsv-template">
            <h3 id="ecsv-template">CSV template</h3>
            <p>The download contains the header only. Here are two example rows.</p>
            <div class="ecsv-scroll ecsv-example">
                <table class="ecsv-table">
                    <thead><tr><th scope="col">enrollmentno.</th><th scope="col">batch</th><th scope="col">div</th></tr></thead>
                    <tbody><tr><td>24BT04169</td><td>Batch 1</td><td>Division A</td></tr>
                    <tr><td>24bt04170</td><td></td><td></td></tr></tbody>
                </table>
            </div>
            <a class="ecsv-button ecsv-outline" href="<?=s($templateurl->out(false))?>" download="enrolment-template.csv">Download CSV template</a>
        </section>
        <section class="ecsv-card" aria-labelledby="ecsv-upload">
            <h3 id="ecsv-upload">Upload completed CSV</h3>
            <form action="<?=s($base->out(false))?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="id" value="<?=$id?>">
                <input type="hidden" name="action" value="preview">
                <input type="hidden" name="sesskey" value="<?=s(sesskey())?>">
                <input type="hidden" name="MAX_FILE_SIZE" value="524288">
                <label for="ecsv-file">Choose a .csv file</label>
                <input class="ecsv-file" id="ecsv-file" type="file" accept=".csv,text/csv" name="roster" required aria-describedby="ecsv-limit">
                <small id="ecsv-limit">Up to 1,000 data lines and 512 KiB</small>
                <div class="ecsv-actions"><button class="ecsv-button" type="submit">Preview import</button></div>
            </form>
        </section>
    </div>
    <?php } else {
        $counts = $preview['counts'];
        $overlap = $counts['overlap'];
        ?>
    <section class="ecsv-card" aria-labelledby="ecsv-review">
        <h3 id="ecsv-review">Review import</h3>
        <p>Check the changes for <?=count($preview['items'])?> <?=count($preview['items']) === 1 ? 'student' : 'students'?>. Nothing has been saved yet.</p>
        <dl class="ecsv-totals">
            <?php foreach (['enrol' => 'New enrolments', 'batches' => 'Batch additions', 'divisions' => 'Division additions', 'unchanged' => 'Unchanged students'] as $k => $label) { ?>
                <div><dt><?=$label?></dt><dd><?=$counts[$k]?></dd></div>
            <?php } ?>
        </dl>
        <?php if ($counts['newbatches'] || $counts['newdivisions']) { ?>
            <section class="ecsv-note" aria-label="New batches and divisions">
                <strong>New batches and divisions to be created</strong>
                <p>Check the names below for spelling mistakes. They will be created when you confirm the import.</p>
                <?php foreach (['batch' => 'New batches', 'div' => 'New divisions'] as $kind => $label) { ?>
                    <?php if ($preview['create'][$kind]) { ?>
                        <div class="ecsv-name-list"><strong><?=$label?> (<?=count($preview['create'][$kind])?>)</strong>
                            <?php foreach ($preview['create'][$kind] as $name) { ?><span class="ecsv-tag ecsv-add"><?=s($name)?></span><?php } ?>
                        </div>
                    <?php } ?>
                <?php } ?>
            </section>
        <?php } ?>
        <?php if ($counts['enrol']) { ?>
            <p>New students will use Manual enrolments and the <strong>students</strong> role. Duration: <?= $preview['period'] ? s(format_time($preview['period'])) : 'No expiry' ?>.</p>
        <?php } ?>
        <div class="ecsv-scroll" tabindex="0" aria-label="Students and proposed changes">
        <table class="ecsv-table ecsv-review-table">
            <thead><tr><th scope="col">Row(s)</th><th scope="col">Student</th><th scope="col">Enrolment</th><th scope="col">Batch</th><th scope="col">Division</th></tr></thead>
            <tbody>
            <?php foreach ($preview['items'] as $item) { ?>
                <tr>
                    <td><?=s($item['rows'])?></td>
                    <td><strong><?=s($item['name'])?></strong><br><span><?=s($item['number'])?></span></td>
                    <td><span class="ecsv-tag <?=$item['enrol'] ? 'ecsv-add' : ''?>"><?=$item['enrol'] ? 'Enrol' : 'Already enrolled'?></span></td>
                    <td>
                        <?php foreach ($item['currentbatches'] as $name) { ?><span class="ecsv-tag"><?=s($name)?></span><?php } ?>
                        <?php foreach ($item['add'] as $bid => $name) { ?><span class="ecsv-tag ecsv-add">+ <?=s($name)?><?=$bid < 0 ? ' (New)' : ''?></span><?php } ?>
                        <?php if (!$item['currentbatches'] && !$item['add']) { ?>—<?php } ?>
                        <?php if ($item['overlap']) { ?><strong class="ecsv-flag">Multiple batches</strong><?php } ?>
                    </td>
                    <td>
                        <?php if ($item['currentdiv']) { ?><span class="ecsv-tag"><?=s($item['currentdiv']['name'])?></span><?php }
                        else if ($item['div']) { ?><span class="ecsv-tag ecsv-add">+ <?=s(implode('', $item['div']))?><?=key($item['div']) < 0 ? ' (New)' : ''?></span><?php }
                        else { ?>—<?php } ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
        <?php if ($token) { ?>
        <form action="<?=s($base->out(false))?>" method="post">
            <input type="hidden" name="id" value="<?=$id?>">
            <input type="hidden" name="sesskey" value="<?=s(sesskey())?>">
            <input type="hidden" name="ticket" value="<?=s($token)?>">
            <input type="hidden" name="payload" value="<?=base64_encode($raw)?>">
            <?php if ($overlap) { ?>
            <div class="ecsv-note">
                <strong><?=$overlap?> <?=$overlap === 1 ? 'student will belong' : 'students will belong'?> to multiple batches.</strong>
                <label><input type="checkbox" name="overlap" value="1" required> I confirm the additional batch memberships marked above.</label>
            </div>
            <?php } ?>
            <div class="ecsv-actions">
                <button type="submit" class="ecsv-button" name="action" value="confirm">Confirm import</button>
                <button type="submit" class="ecsv-button ecsv-outline" formnovalidate name="action" value="cancel">Cancel</button>
                <small>This preview expires in 15 minutes.</small>
            </div>
        </form>
        <?php } else { ?>
        <p class="ecsv-ok">All requested enrolments and memberships already exist. No changes are needed.</p>
        <a href="<?=s($base->out(false))?>">Preview another file</a>
        <?php } ?>
    </section>
    <?php } ?>
</div>
