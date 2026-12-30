import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Menu, Transition } from '@headlessui/react';
import { Bell, BookOpen, Check, HelpCircle, LifeBuoy, LogOut, Monitor, Moon, Sun, User } from 'lucide-react';
import { DashboardProvider, NotificationsBell } from '@okjt/dashboard';
import { notify } from '@/Components/Toast';
import { useDashboardTheme } from '@/hooks/useTheme';
import { bellApi } from './bellApi';

// The dashboard header's own menus (the kit's shell places them; see DashboardLayout).

const SHOWN = 5;
const showWhole = (el) => el?.scrollIntoView({ block: 'nearest' });

function NotificationsPanel({ notifications, unreadCount, markRead, markAllRead, close }) {
    const [all, setAll] = useState(false);
    const [openId, setOpenId] = useState(null);
    const failed = () => notify.error("That didn't save. Check your connection and try again.");

    // Opens the page it is about, or its message here when it has no page.
    const open = (n) => {
        if (!n.read_at) markRead(n.id).catch(failed);
        if (n.link) {
            close();
            router.visit(n.link);
        } else {
            setOpenId((id) => (id === n.id ? null : n.id));
        }
    };

    return (
        <div className="dashboard-layout__menu-items" role="region" aria-label="Notifications">
            <div className="dashboard-layout__menu-header flex items-center justify-between">
                <h3 className="dashboard-layout__menu-title">Recent Activity</h3>
                {unreadCount > 0 && (
                    <button type="button" className="dashboard-layout__menu-footer-link" onClick={() => markAllRead().catch(failed)}>Mark All Read</button>
                )}
            </div>
            <div className={`dashboard-layout__menu-list ${all ? 'max-h-96 overflow-y-auto' : ''}`}>
                {notifications.length === 0 ? (
                    <div className="dashboard-layout__menu-empty">
                        <Bell size={20} className="text-gray-300 mb-2" />
                        <p className="text-xs text-gray-400">No notifications yet</p>
                    </div>
                ) : (all ? notifications : notifications.slice(0, SHOWN)).map((n) => (
                    <button key={n.id} type="button" onClick={() => open(n)} aria-expanded={n.link ? undefined : openId === n.id}
                        className="dashboard-layout__menu-item hover:bg-black/5 focus-visible:bg-black/5">
                        <div className={`dashboard-layout__menu-dot ${n.read_at ? 'bg-transparent' : 'dashboard-layout__menu-dot--warning'}`} />
                        <div className="dashboard-layout__menu-item-content">
                            <p className="dashboard-layout__menu-item-title">{n.title}{!n.read_at && <span className="sr-only"> (unread)</span>}</p>
                            {openId === n.id && <p ref={showWhole} className="mt-1 text-xs text-body">{n.message}</p>}
                            <p className="dashboard-layout__menu-item-time">{n.time}</p>
                        </div>
                    </button>
                ))}
            </div>
            {!all && notifications.length > SHOWN && (
                <div className="dashboard-layout__menu-footer">
                    <button type="button" className="dashboard-layout__menu-footer-link" onClick={() => setAll(true)}>View All Notifications</button>
                </div>
            )}
        </div>
    );
}

const bellSettings = { api: bellApi };

/**
 * The kit's bell (it fetches, marks read and closes), drawn as TenaFi's header
 * menus. Its API is its own: given to the whole dashboard, the kit would also
 * ask for who else is online, which TenaFi doesn't have.
 */
export function NotificationsMenu() {
    return (
        <DashboardProvider dashboard={bellSettings}>
            <NotificationsBell
                markOnePath="/notifications/:id/read"
                renderButton={({ open, toggle, unreadCount }) => (
                    <button type="button" onClick={toggle} className="dashboard-layout__menu-button" aria-expanded={open}
                        aria-label={unreadCount > 0 ? `Notifications, ${unreadCount} unread` : 'Notifications'}>
                        <div className="dashboard-layout__menu-icon-wrapper">
                            <Bell size={14} />
                            {unreadCount > 0 && <div className="dashboard-layout__menu-badge"></div>}
                        </div>
                        <span className="dashboard-layout__action-label">Notifications</span>
                    </button>
                )}
                renderPanel={(bell) => <NotificationsPanel {...bell} />}
            />
        </DashboardProvider>
    );
}

/** Light, dark or follow the device (remembered on this device). */
export function ThemeMenu() {
    const { theme, setTheme, dark } = useDashboardTheme();

    return (
        <Menu as="div" className="dashboard-layout__menu">
            <Menu.Button className="dashboard-layout__menu-button" aria-label={`Theme: ${theme}`}>
                {dark ? <Moon size={14} /> : <Sun size={14} />}
                <span className="dashboard-layout__action-label">Theme</span>
            </Menu.Button>
            <Transition
                as={React.Fragment}
                enter="transition ease-out duration-200"
                enterFrom="opacity-0 translate-y-1"
                enterTo="opacity-100 translate-y-0"
                leave="transition ease-in duration-150"
                leaveFrom="opacity-100 translate-y-0"
                leaveTo="opacity-0 translate-y-1"
            >
                <Menu.Items className="dashboard-layout__menu-items--narrow">
                    <div className="dashboard-layout__menu-list">
                        {[['light', 'Light', Sun], ['dark', 'Dark', Moon], ['system', 'Match device', Monitor]].map(([value, label, Icon]) => (
                            <Menu.Item key={value}>
                                {({ active }) => (
                                    <button type="button" onClick={() => setTheme(value)} aria-pressed={theme === value}
                                        className={`dashboard-layout__help-item ${active ? 'dashboard-layout__help-item--active' : ''} ${theme === value ? 'dashboard-layout__help-item--current' : ''}`}>
                                        <div className="dashboard-layout__help-item-icon"><Icon size={14} className="dashboard-layout__help-item-icon-svg" /></div>
                                        {label}
                                        {theme === value && <Check size={14} className="ml-auto" aria-hidden="true" />}
                                    </button>
                                )}
                            </Menu.Item>
                        ))}
                    </div>
                </Menu.Items>
            </Transition>
        </Menu>
    );
}

export function HelpMenu() {
    return (
        <Menu as="div" className="dashboard-layout__menu">
            <Menu.Button className="dashboard-layout__menu-button" aria-label="Help">
                <HelpCircle size={14} />
                <span className="dashboard-layout__action-label">Help</span>
            </Menu.Button>
            <Transition
                as={React.Fragment}
                enter="transition ease-out duration-200"
                enterFrom="opacity-0 translate-y-1"
                enterTo="opacity-100 translate-y-0"
                leave="transition ease-in duration-150"
                leaveFrom="opacity-100 translate-y-0"
                leaveTo="opacity-0 translate-y-1"
            >
                <Menu.Items className="dashboard-layout__menu-items--narrow">
                    <div className="dashboard-layout__menu-list">
                        <Menu.Item>
                            {({ active }) => (
                                <Link href={route('help')} className={`dashboard-layout__help-item ${active ? 'dashboard-layout__help-item--active' : ''}`}>
                                    <div className="dashboard-layout__help-item-icon"><BookOpen size={14} className="dashboard-layout__help-item-icon-svg" /></div>
                                    Help Center
                                </Link>
                            )}
                        </Menu.Item>
                        <Menu.Item>
                            {({ active }) => (
                                <Link href={`${route('help')}?a=contact`} className={`dashboard-layout__help-item ${active ? 'dashboard-layout__help-item--active' : ''}`}>
                                    <div className="dashboard-layout__help-item-icon"><LifeBuoy size={14} className="dashboard-layout__help-item-icon-svg" /></div>
                                    Contact Support
                                </Link>
                            )}
                        </Menu.Item>
                    </div>
                </Menu.Items>
            </Transition>
        </Menu>
    );
}

export function ProfileMenu() {
    const { auth } = usePage().props;
    const logout = (e) => {
        e.preventDefault();
        router.post(route('logout'));
    };

    return (
        <Menu as="div" className="dashboard-layout__menu">
            <Menu.Button className="dashboard-layout__profile-button">
                {auth.user.first_name?.charAt(0) || auth.user.username.charAt(0)}
            </Menu.Button>
            <Transition
                as={React.Fragment}
                enter="transition ease-out duration-200"
                enterFrom="opacity-0 translate-y-1"
                enterTo="opacity-100 translate-y-0"
                leave="transition ease-in duration-150"
                leaveFrom="opacity-100 translate-y-0"
                leaveTo="opacity-0 translate-y-1"
            >
                <Menu.Items className="dashboard-layout__menu-items--profile">
                    <div className="dashboard-layout__profile-header">
                        <p className="dashboard-layout__profile-name">{auth.user.first_name} {auth.user.last_name}</p>
                        <p className="dashboard-layout__profile-email">{auth.user.email}</p>
                    </div>
                    <div className="dashboard-layout__menu-list">
                        <Menu.Item>
                            {({ active }) => (
                                <Link
                                    href={route('profile.edit')}
                                    className={`dashboard-layout__profile-item ${active ? 'dashboard-layout__profile-item--active' : ''}`}
                                >
                                    <div className="dashboard-layout__profile-item-icon"><User size={14} className="dashboard-layout__profile-item-icon-svg" /></div>
                                    Account Settings
                                </Link>
                            )}
                        </Menu.Item>
                        <Menu.Item>
                            {({ active }) => (
                                <button
                                    onClick={logout}
                                    className={`dashboard-layout__sign-out group ${active ? 'dashboard-layout__sign-out--active' : 'dashboard-layout__sign-out--inactive'}`}
                                >
                                    <div className={`dashboard-layout__sign-out-icon ${active ? 'dashboard-layout__sign-out-icon--active' : 'dashboard-layout__sign-out-icon--inactive'}`}><LogOut size={14} /></div>
                                    Sign Out
                                </button>
                            )}
                        </Menu.Item>
                    </div>
                </Menu.Items>
            </Transition>
        </Menu>
    );
}
