<?php
/**
 * @copyright Copyright (c) 2024 Conduction B.V. <info@conduction.nl>
 * @license EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

use OCP\Util;

$appId = OCA\Filinq\AppInfo\Application::APP_ID;
// Shared chunks must load before the entry — settings expects Vue /
// @nextcloud/vue / @conduction/nextcloud-vue / pinia / vue-material-design-icons
// to be resolved by the time its chunkOnLoad callback runs.
// See webpack.config.js `splitChunks.cacheGroups`.
// nextcloud-vue's stylesheet (LibraryStylesheetCopy, as templates/index.php links it): the
// admin shell's board look and its underline tab strip live there (admin-settings-tabs).
Util::addStyle($appId, 'nextcloud-vue');
Util::addScript($appId, $appId . '-shared-vendor');
Util::addScript($appId, $appId . '-shared-nc-vue');
Util::addScript($appId, $appId . '-settings');
Util::addStyle($appId, 'main');

/** @var array $_ */
/** @var \OCP\IL10N $l */
?>

<div id="admin-settings" class="section"></div>