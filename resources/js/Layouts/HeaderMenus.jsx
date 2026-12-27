import React from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Menu, Transition } from '@headlessui/react';
import { Bell, BookOpen, Check, HelpCircle, LifeBuoy, LogOut, Monitor, Moon, Sun, User } from 'lucide-react';
import { useDashboardTheme } from '@/hooks/useTheme';

// The dashboard header's own menus (the kit's shell places them; see DashboardLayout).

export function NotificationsMenu() {
    const notifications = usePage().props.auth.notifications || [];

    return (
        <Menu as="div" className="dashboard-layout__menu">
            <Menu.Button className="dashboard-layout__menu-button" aria-label="Notifications">
                    <div className="dashboard-layout__menu-icon-wrapper">
                    <Bell size={14} />
                    {notifications.some(n => !n.read_at) && <div className="dashboard-layout__menu-badge"></div>}
                </div>
                <span className="dashboard-layout__action-label">Notifications</span>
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
                <Menu.Items className="dashboard-layout__menu-items">
                    <div className="dashboard-layout__menu-header">
                        <h3 className="dashboard-layout__menu-title">Recent Activity</h3>
                    </div>
                    <div className="dashboard-layout__menu-list">
                        {notifications.length === 0 ? (
                            <div className="dashboard-layout__menu-empty">
                                <Bell size={20} className="text-gray-300 mb-2" />
                                <p className="text-xs text-gray-400">No notifications yet</p>
                            </div>
                        ) : notifications.map((n) => (
                            <Menu.Item key={n.id}>
                                {({ active }) => (
                                    <button className={`dashboard-layout__menu-item ${active ? 'dashboard-layout__menu-item--active' : ''}`}>
                                        <div className={`dashboard-layout__menu-dot ${n.type === 'success' ? 'dashboard-layout__menu-dot--success' : 'dashboard-layout__menu-dot--warning'}`} />
                                        <div className="dashboard-layout__menu-item-content">
                                            <p className="dashboard-layout__menu-item-title">{n.title}</p>
                                            <p className="dashboard-layout__menu-item-time">{n.time}</p>
                                        </div>
                                    </button>
                                )}
                            </Menu.Item>
                        ))}
                    </div>
                    <div className="dashboard-layout__menu-footer">
                        <button className="dashboard-layout__menu-footer-link">View All Notifications</button>
                    </div>
                </Menu.Items>
            </Transition>
        </Menu>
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
