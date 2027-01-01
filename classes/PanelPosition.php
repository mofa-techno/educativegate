<?php

/**
 * @file classes/PanelPosition.php
 *
 * @class PanelPosition
 *
 * @brief Puts the EducativeGate panel into the rendered Submission stage:
 *  below Submission Files and above Pre-Review Discussions, so the editor
 *  sees the file first and then runs the check.
 */

namespace EducativeGate;

class PanelPosition
{
    public static function insert(string $html, string $panel): string
    {
        // Right before the discussions' element (its script, before it, runs when the page is ready).
        if (strpos($html, 'submissionFilesGridDiv') !== false
            && preg_match('/<div\b[^>]*\bid="queriesGrid"/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1];
        } else {
            // Another template: at the top of the stage, as before.
            $marker = '<div class="pkp_workflow_content">';
            $at = strpos($html, $marker);
            $pos = $at === false ? 0 : $at + strlen($marker);
        }
        return substr($html, 0, $pos) . $panel . substr($html, $pos);
    }
}
