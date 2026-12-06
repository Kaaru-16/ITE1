<?php
$workspaceLinks = [
    ['Departure inventory', 'departureInventoryView', false, '<path d="M4 4h16v16H4zM4 9h16m-11 4h6m-6 3h4"/>'],
    ['Booking Queue', 'staffQueueView', false, '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16m-12 4h4m-4 3h7"/>'],
    ['Tour Packages', 'packageInventoryView', true, '<path d="M3 7l9-4 9 4-9 4zM3 7v10l9 4 9-4V7M12 11v10"/>'],
    ['Passenger Records', 'passengerRecordsView', true, '<circle cx="8" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2 20v-1a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v1m1-6h3a4 4 0 0 1 4 4v2"/>'],
    ['Admin Overview', 'adminDashboardView', true, '<path d="M4 4v16h16M8 16v-4m4 4V8m4 8v-6m4 6V5"/>'],
    ['Staff Management', 'staffManagementView', true, '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m3-15a3 3 0 0 1 0 6m3 9v-2a4 4 0 0 0-3-4"/>'],
    ['Account Settings', 'profileView', false, '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>'],
];
?>
<aside id="workspaceSidebar" class="workspace-sidebar profile-menu hidden" aria-label="Guild Portal navigation">
    <button id="workspaceAccount" class="sidebar-trigger" type="button" aria-label="Open workspace menu" aria-expanded="false" aria-controls="workspaceMenu">
        <span id="workspaceAvatar" class="avatar-circle" aria-hidden="true"></span>
    </button>
    <div id="workspaceMenu" class="sidebar-menu hidden">
        <div class="sidebar-identity">
            <strong id="workspaceUserName"></strong>
            <span id="workspaceUserRole"></span>
        </div>
        <nav class="sidebar-links" aria-label="Workspace">
            <?php foreach ($workspaceLinks as [$label, $view, $adminOnly, $icon]): ?>
                <button class="sidebar-link<?= $adminOnly ? ' hidden' : '' ?>" type="button" data-workspace-view="<?= $view ?>"<?= $adminOnly ? ' data-admin-only' : '' ?>>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><?= $icon ?></svg>
                    <?= $label ?>
                </button>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-footer">
            <span>Appearance</span>
            <button id="themeToggleNav" class="theme-switch" type="button" aria-label="Switch color theme">
                <span class="sun-icon"><img src="../shared/image/portal-sun.svg" alt=""></span>
                <span class="moon-icon"><img src="../shared/image/portal-moon.svg" alt=""></span>
            </button>
            <button id="workspaceSignOutBtn" class="sidebar-link" type="button">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M11 4H5v16h6m-2-8h12m-4-4 4 4-4 4"/></svg>
                Sign out
            </button>
        </div>
    </div>
</aside>
