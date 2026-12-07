<?php
/**
 * 1.3.0 -> 1.3.1: the new-question notification mail linked to an empty address.
 * No schema change.
 *
 * @author    MEG Venture
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_3_1($module)
{
    return true;
}