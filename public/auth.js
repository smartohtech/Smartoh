/**
 * Smartoh Technologies - Supabase Authentication, Session Sync & Realtime DB Handler (auth.js)
 * Compatible with Vercel Serverless Deployment + Supabase (PostgreSQL, Auth & Realtime)
 */
(function (window, document) {
    'use strict';

    const SUPABASE_CDN_URL = 'https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2/dist/umd/supabase.min.js';

    function getMetaContent(name) {
        const el = document.querySelector(`meta[name="${name}"]`);
        return el ? (el.getAttribute('content') || '').trim() : '';
    }

    function resolveConfig() {
        const globalCfg = window.SUPABASE_CONFIG || {};
        const url =
            globalCfg.url ||
            getMetaContent('supabase-url') ||
            localStorage.getItem('SMARTOH_SUPABASE_URL') ||
            '';
        const anonKey =
            globalCfg.anonKey ||
            getMetaContent('supabase-anon-key') ||
            localStorage.getItem('SMARTOH_SUPABASE_ANON_KEY') ||
            '';
        const csrfToken =
            globalCfg.csrfToken ||
            getMetaContent('csrf-token') ||
            (document.querySelector('input[name="_token"]') || {}).value ||
            '';

        return { url, anonKey, csrfToken };
    }

    function loadSupabaseSdk() {
        return new Promise((resolve, reject) => {
            if (window.supabase && typeof window.supabase.createClient === 'function') {
                return resolve(window.supabase);
            }
            const existingScript = document.querySelector('script[data-supabase-sdk]');
            if (existingScript) {
                existingScript.addEventListener('load', () => resolve(window.supabase));
                existingScript.addEventListener('error', reject);
                return;
            }
            const script = document.createElement('script');
            script.src = SUPABASE_CDN_URL;
            script.async = true;
            script.setAttribute('data-supabase-sdk', 'true');
            script.onload = () => resolve(window.supabase);
            script.onerror = (err) => reject(err);
            document.head.appendChild(script);
        });
    }

    const SmartohAuth = {
        client: null,
        user: null,
        session: null,
        initialized: false,
        listeners: [],

        /**
         * Initialize Supabase Client & Auth State Listener
         */
        async init(customConfig = {}) {
            // Local Laravel authentication deployment.
            this.client = null;
            this.initialized = false;
            this.bindDomForms();
            return null;

            if (customConfig.url) localStorage.setItem('SMARTOH_SUPABASE_URL', customConfig.url);
            if (customConfig.anonKey) localStorage.setItem('SMARTOH_SUPABASE_ANON_KEY', customConfig.anonKey);

            const { url, anonKey } = resolveConfig();
            if (!url || !anonKey || url.includes('your_supabase_project_ref')) {
                this.initialized = false;
                this.bindDomForms();
                return null;
            }

            try {
                const sdk = await loadSupabaseSdk();
                if (!sdk || typeof sdk.createClient !== 'function') {
                    this.bindDomForms();
                    return null;
                }

                this.client = sdk.createClient(url, anonKey, {
                    auth: {
                        persistSession: true,
                        autoRefreshToken: true,
                        detectSessionInUrl: true,
                        storageKey: 'smartoh.supabase.auth.token',
                    },
                });

                const { data } = await this.client.auth.getSession();
                this.session = data ? data.session : null;
                this.user = this.session ? this.session.user : null;
                this.initialized = true;

                this.client.auth.onAuthStateChange((event, session) => {
                    this.session = session;
                    this.user = session ? session.user : null;
                    this.listeners.forEach((cb) => {
                        try {
                            cb(event, session, this.user);
                        } catch (e) {
                            console.error('[SmartohAuth] Listener error:', e);
                        }
                    });
                });

                this.bindDomForms();
                return this.client;
            } catch (err) {
                console.warn('[SmartohAuth] Supabase initialization skipped or failed:', err);
                this.bindDomForms();
                return null;
            }
        },

        /**
         * Check whether Supabase client is configured and active
         */
        isConfigured() {
            return Boolean(this.client && this.initialized);
        },

        /**
         * Subscribe to authentication state changes
         */
        onAuthStateChange(callback) {
            if (typeof callback === 'function') {
                this.listeners.push(callback);
            }
        },

        /**
         * Get current active Supabase session
         */
        async getSession() {
            if (!this.client) return null;
            const { data, error } = await this.client.auth.getSession();
            if (error) throw error;
            this.session = data.session;
            return data.session;
        },

        /**
         * Get current authenticated Supabase user
         */
        async getCurrentUser() {
            if (!this.client) return null;
            const { data, error } = await this.client.auth.getUser();
            if (error) return null;
            this.user = data.user;
            return data.user;
        },

        /**
         * Sign in with Email & Password via Supabase Auth + Backend Session Sync
         */
        async signIn(email, password, remember = true) {
            if (!this.client) {
                await this.init();
            }

            if (this.client) {
                const { data, error } = await this.client.auth.signInWithPassword({
                    email: String(email).trim(),
                    password: String(password),
                });

                if (!error && data && data.session) {
                    this.session = data.session;
                    this.user = data.user;

                    // Sync with backend session if endpoint is available
                    const syncResult = await this.syncBackendSession({
                        email,
                        password,
                        remember,
                        access_token: data.session.access_token,
                        supabase_user_id: data.user ? data.user.id : null,
                        user_metadata: data.user ? data.user.user_metadata : {},
                    });

                    return {
                        success: true,
                        provider: 'supabase',
                        user: data.user,
                        session: data.session,
                        redirectTo: (syncResult && syncResult.redirect_to) || this.resolveRoleRedirect(data.user),
                    };
                }

                // Return Supabase error details if fallback is not desired
                if (error) {
                    return {
                        success: false,
                        provider: 'supabase',
                        error: error.message || 'Invalid login credentials.',
                    };
                }
            }

            return {
                success: false,
                provider: 'local',
                error: 'Supabase client not configured; using server authentication.',
            };
        },

        /**
         * Register new ISP Operator in Supabase Auth & ISP Applications table
         */
        async signUpIsp(payload) {
            if (!this.client) {
                await this.init();
            }

            if (!this.client) {
                return {
                    success: false,
                    provider: 'local',
                    error: 'Supabase client not initialized.',
                };
            }

            const metadata = {
                company_name: payload.company_name || '',
                subdomain: (payload.subdomain || '').toLowerCase(),
                full_name: payload.contact_name || '',
                phone: payload.phone || '',
                country: payload.country || 'Kenya',
                address: payload.address || '',
                network_type: payload.network_type || 'Fiber FTTH / GPON',
                current_subscribers: Number(payload.current_subscribers || 0),
                hardware_type: payload.hardware_type || 'MikroTik CCR2004',
                saas_plan_id: payload.saas_plan_id || null,
                billing_interval: payload.billing_interval || 'monthly',
                role: 'isp_admin',
            };

            const { data, error } = await this.client.auth.signUp({
                email: String(payload.email).trim(),
                password: String(payload.password),
                options: {
                    data: metadata,
                },
            });

            if (error) {
                return {
                    success: false,
                    provider: 'supabase',
                    error: error.message || 'Unable to register account with Supabase.',
                };
            }

            return {
                success: true,
                provider: 'supabase',
                user: data.user,
                session: data.session,
            };
        },

        /**
         * Send Password Reset Email via Supabase Auth
         */
        async resetPassword(email) {
            if (!this.client) {
                await this.init();
            }
            if (!this.client) {
                return {
                    success: false,
                    error: 'Supabase URL and Anon Key must be configured to send password reset emails.',
                };
            }

            const { error } = await this.client.auth.resetPasswordForEmail(String(email).trim(), {
                redirectTo: window.location.origin + '/login?reset=1',
            });

            if (error) {
                return { success: false, error: error.message };
            }

            return {
                success: true,
                message: 'Password recovery instructions have been sent to your email.',
            };
        },

        /**
         * Update authenticated user's password
         */
        async updatePassword(newPassword) {
            if (!this.client) {
                await this.init();
            }
            if (!this.client) {
                return { success: false, error: 'Supabase client is not initialized.' };
            }

            const { data, error } = await this.client.auth.updateUser({
                password: String(newPassword),
            });

            if (error) {
                return { success: false, error: error.message };
            }

            return { success: true, user: data.user };
        },

        /**
         * Sign out from Supabase Auth and clear local tokens
         */
        async signOut() {
            if (this.client) {
                try {
                    await this.client.auth.signOut();
                } catch (e) {
                    console.warn('[SmartohAuth] signOut warning:', e);
                }
            }
            this.session = null;
            this.user = null;
            localStorage.removeItem('smartoh.supabase.auth.token');
        },

        /**
         * Synchronize Supabase Auth session with Laravel / Vercel PHP backend session
         */
        async syncBackendSession(payload) {
            const { csrfToken } = resolveConfig();
            try {
                const response = await fetch('/auth/supabase/callback', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                });

                if (response.ok) {
                    return await response.json();
                }
            } catch (e) {
                console.warn('[SmartohAuth] Backend session sync skipped:', e);
            }
            return null;
        },

        /**
         * Determine default role redirect URL
         */
        resolveRoleRedirect(user) {
            const role =
                (user && user.user_metadata && user.user_metadata.role) ||
                (user && user.app_metadata && user.app_metadata.role) ||
                'isp_admin';

            if (role === 'super_admin') return '/platform';
            if (role === 'client') return '/portal';
            return '/dashboard';
        },

        /**
         * Direct Supabase Database & Realtime Helper (PostgREST + Realtime Channels)
         */
        db: {
            async select(table, { columns = '*', filters = {}, order = null, limit = null } = {}) {
                if (!SmartohAuth.client) await SmartohAuth.init();
                if (!SmartohAuth.client) throw new Error('Supabase client not initialized.');

                let query = SmartohAuth.client.from(table).select(columns);
                Object.entries(filters).forEach(([col, val]) => {
                    query = query.eq(col, val);
                });
                if (order && order.column) {
                    query = query.order(order.column, { ascending: order.ascending !== false });
                }
                if (limit) {
                    query = query.limit(limit);
                }
                const { data, error } = await query;
                if (error) throw error;
                return data;
            },

            async insert(table, values) {
                if (!SmartohAuth.client) await SmartohAuth.init();
                if (!SmartohAuth.client) throw new Error('Supabase client not initialized.');

                const { data, error } = await SmartohAuth.client.from(table).insert(values).select();
                if (error) throw error;
                return data;
            },

            async update(table, match, values) {
                if (!SmartohAuth.client) await SmartohAuth.init();
                if (!SmartohAuth.client) throw new Error('Supabase client not initialized.');

                let query = SmartohAuth.client.from(table).update(values);
                Object.entries(match).forEach(([col, val]) => {
                    query = query.eq(col, val);
                });
                const { data, error } = await query.select();
                if (error) throw error;
                return data;
            },

            async remove(table, match) {
                if (!SmartohAuth.client) await SmartohAuth.init();
                if (!SmartohAuth.client) throw new Error('Supabase client not initialized.');

                let query = SmartohAuth.client.from(table).delete();
                Object.entries(match).forEach(([col, val]) => {
                    query = query.eq(col, val);
                });
                const { data, error } = await query;
                if (error) throw error;
                return data;
            },

            subscribe(table, event = '*', callback) {
                if (!SmartohAuth.client) return null;
                return SmartohAuth.client
                    .channel(`public:${table}`)
                    .on('postgres_changes', { event, schema: 'public', table }, (payload) => {
                        if (typeof callback === 'function') callback(payload);
                    })
                    .subscribe();
            },
        },

        /**
         * Automatically bind Login, Register, Forgot Password & Logout DOM elements
         */
        bindDomForms() {
            // 1. Login Form Binding
            const loginForm =
                document.getElementById('supabase-login-form') ||
                document.querySelector('form[action*="login"]');

            if (loginForm && !loginForm.dataset.supabaseBound) {
                loginForm.dataset.supabaseBound = 'true';
                loginForm.addEventListener('submit', async (e) => {
                    if (!this.isConfigured()) {
                        return; // Allow native server form submission if Supabase keys are not set in browser
                    }

                    e.preventDefault();
                    const submitBtn = loginForm.querySelector('button[type="submit"]');
                    const originalText = submitBtn ? submitBtn.innerHTML : '';
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = 'Authenticating with Supabase...';
                    }

                    const emailInput = loginForm.querySelector('input[name="email"]');
                    const passwordInput = loginForm.querySelector('input[name="password"]');
                    const rememberInput = loginForm.querySelector('input[name="remember"]');

                    const email = emailInput ? emailInput.value : '';
                    const password = passwordInput ? passwordInput.value : '';
                    const remember = rememberInput ? rememberInput.checked : true;

                    try {
                        const result = await this.signIn(email, password, remember);
                        if (result.success && result.redirectTo) {
                            window.location.href = result.redirectTo;
                            return;
                        }
                        // Fallback to standard server POST so existing seeded DB accounts also work seamlessly
                        loginForm.submit();
                    } catch (err) {
                        console.warn('[SmartohAuth] Falling back to server login:', err);
                        loginForm.submit();
                    } finally {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalText;
                        }
                    }
                });
            }

            // 2. Registration Form Binding
            const registerForm =
                document.getElementById('supabase-register-form') ||
                document.querySelector('form[action*="register"]');

            if (registerForm && !registerForm.dataset.supabaseBound) {
                registerForm.dataset.supabaseBound = 'true';
                registerForm.addEventListener('submit', async (e) => {
                    if (!this.isConfigured()) {
                        return;
                    }

                    e.preventDefault();
                    const submitBtn = registerForm.querySelector('button[type="submit"]');
                    const originalText = submitBtn ? submitBtn.innerHTML : '';
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = 'Provisioning on Supabase...';
                    }

                    const formData = new FormData(registerForm);
                    const payload = Object.fromEntries(formData.entries());

                    try {
                        await this.signUpIsp(payload);
                    } catch (err) {
                        console.warn('[SmartohAuth] Supabase signup notice:', err);
                    } finally {
                        // Continue with server onboarding workflow to create IspApplication & AuditLog
                        registerForm.submit();
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalText;
                        }
                    }
                });
            }

            // 3. Forgot Password Trigger Binding
            const forgotTriggers = document.querySelectorAll('[data-supabase-forgot-password]');
            forgotTriggers.forEach((trigger) => {
                if (trigger.dataset.supabaseBound) return;
                trigger.dataset.supabaseBound = 'true';
                trigger.addEventListener('click', async (e) => {
                    e.preventDefault();
                    const emailInput = document.getElementById('email') || document.querySelector('input[name="email"]');
                    const email = (emailInput && emailInput.value) || window.prompt('Enter your registered ISP email address for password recovery:');
                    if (!email) return;

                    const res = await this.resetPassword(email);
                    window.alert(res.message || res.error || 'Password reset request processed.');
                });
            });

            // 4. Logout Form Binding
            const logoutForms = document.querySelectorAll('form[action*="logout"]');
            logoutForms.forEach((form) => {
                if (form.dataset.supabaseBound) return;
                form.dataset.supabaseBound = 'true';
                form.addEventListener('submit', async (e) => {
                    if (!this.isConfigured()) return;
                    e.preventDefault();
                    await this.signOut();
                    form.submit();
                });
            });
        },
    };

    window.SmartohAuth = SmartohAuth;
    window.supabaseAuth = SmartohAuth;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => SmartohAuth.init());
    } else {
        SmartohAuth.init();
    }
})(window, document);
