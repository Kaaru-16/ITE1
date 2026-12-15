import { paintAvatar } from './account-settings.js';
import { post } from './portal-api.js';

export function renderWorkspaceIdentity(user) {
    paintAvatar(document.getElementById('workspaceAvatar'), user.name, user.profile_photo);
    document.getElementById('workspaceUserName').textContent = user.name;
    document.getElementById('workspaceUserRole').textContent =
        user.role_label ?? (user.role === 'admin' ? 'Admin' : 'Staff');
    document.querySelectorAll('[data-admin-only]').forEach(link => {
        link.classList.toggle('hidden', user.role !== 'admin');
    });
}

export function bindWorkspaceMenu({ onEscape, afterSignOut }) {
    const sidebar = document.getElementById('workspaceSidebar');
    const trigger = document.getElementById('workspaceAccount');
    const menu = document.getElementById('workspaceMenu');
    let pinned = false;

    function setOpen(open) {
        trigger.setAttribute('aria-expanded', String(open));
        trigger.setAttribute('aria-label', open ? 'Close workspace menu' : 'Open workspace menu');
        sidebar.classList.toggle('expanded', open);
        menu.classList.toggle('hidden', !open);
    }

    const close = () => {
        pinned = false;
        setOpen(false);
    };
    trigger.addEventListener('click', () => {
        pinned = !pinned;
        setOpen(pinned);
    });
    sidebar.addEventListener('pointerenter', event => {
        if (event.pointerType === 'mouse') setOpen(true);
    });
    sidebar.addEventListener('pointerleave', () => {
        if (!pinned && !sidebar.contains(document.activeElement)) close();
    });
    sidebar.addEventListener('focusout', event => {
        if (!pinned && !sidebar.contains(event.relatedTarget) && !sidebar.matches(':hover')) close();
    });
    document.addEventListener('pointerdown', event => {
        if (!sidebar.contains(event.target)) close();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || event.repeat || document.querySelector('dialog[open]')) return;
        if (sidebar.classList.contains('expanded')) {
            if (sidebar.contains(document.activeElement)) trigger.focus();
            close();
            event.preventDefault();
        } else {
            onEscape?.(event);
        }
    });
    document.getElementById('workspaceSignOutBtn').addEventListener('click', async () => {
        const result = await post('logout');
        if (result.success) afterSignOut();
        else window.alert(result.error || 'Sign-out failed. Try again.');
    });

    return close;
}
