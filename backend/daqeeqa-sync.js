/**
 * Daqeeqa Sync Layer
 * يربط localStorage الموجود في admin.html و index.html بالـ Backend API
 * بدون الحاجة لتعديل الكود الحالي
 *
 * الاستخدام: أضف <script src="daqeeqa-sync.js"></script> قبل </body>
 */

(function() {
    'use strict';

    const API_BASE = window.DAQEEQA_API_BASE || '/daqeeqa-car/api';
    const POLL_INTERVAL = 30000; // 30 ثانية للتحديث التلقائي
    const SYNC_DEBOUNCE = 2000;  // 2 ثانية تأخير للحفظ

    // ===== Mapping بين localStorage keys والـ API endpoints =====
    const KEY_MAP = {
        'daqeeqa_cars_v2':         { endpoint: 'cars',     field: 'cars',     transform: transformCars },
        'daqeeqa_banks_policy_v1': { endpoint: 'finance',  field: 'entities', transform: transformBanks },
        'daqeeqa_agent_info_v1':   { endpoint: 'settings', field: 'settings', isObject: true },
        'daqeeqa_docs_v1':         { endpoint: 'settings', field: 'settings', settingKey: 'docs' },
        'daqeeqa_financing_v1':    { endpoint: 'settings', field: 'settings', settingKey: 'financing_offers' },
        'daqeeqa_policy_v1':       { endpoint: 'settings', field: 'settings', settingKey: 'policy' },
        'daqeeqa_pdf_v1':          { endpoint: 'settings', field: 'settings', settingKey: 'pdf' }
    };

    // ===== Auth State =====
    let isAuthenticated = false;
    let currentUser = null;

    // ===== API Helper =====
    // يستخدم POST + _method override تلقائياً لـ PUT/DELETE/PATCH
    // (متوافق مع الاستضافات اللي تحجب methods معينة مثل Hostinger Shared)
    async function apiCall(endpoint, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const needsOverride = ['PUT', 'DELETE', 'PATCH'].includes(method);

        const queryParams = new URLSearchParams(options.query || {});
        if (needsOverride) queryParams.set('_method', method);

        const url = `${API_BASE}/${endpoint}.php${queryParams.toString() ? '?' + queryParams.toString() : ''}`;

        const config = {
            method: needsOverride ? 'POST' : method,
            credentials: 'include',
            headers: { 'Content-Type': 'application/json', ...options.headers }
        };
        if (options.body) config.body = JSON.stringify(options.body);

        try {
            const res = await fetch(url, config);
            const text = await res.text();
            let data;
            try { data = JSON.parse(text); }
            catch { data = { success: false, message: `Non-JSON response (HTTP ${res.status})`, raw: text.slice(0, 200) }; }

            if (!data.success) {
                console.warn(`[Daqeeqa] API ${endpoint} (${method}):`, data.message || data);
                return { success: false, error: data };
            }
            return data;
        } catch (err) {
            console.error(`[Daqeeqa] Network error on ${endpoint}:`, err);
            return { success: false, error: { message: 'خطأ في الاتصال' } };
        }
    }

    // ===== Data Transformations =====
    function transformCars(carsFromAPI) {
        return carsFromAPI.map(c => ({
            id: c.id,
            brand: c.brand,
            model: c.model,
            year: c.year,
            price: parseFloat(c.price),
            financePrice: c.finance_price ? parseFloat(c.finance_price) : null,
            color: c.color,
            transmission: c.transmission,
            fuel: c.fuel_type,
            mileage: c.mileage,
            description: c.description,
            specs: c.specifications || {},
            status: c.status,
            featured: !!c.is_featured,
            image: c.primary_image,
            imageCount: c.image_count,
            createdAt: c.created_at
        }));
    }

    function transformBanks(entitiesFromAPI) {
        return entitiesFromAPI.map(e => ({
            id: e.id,
            name: e.name,
            logo: e.logo_url,
            phone: e.contact_phone,
            notes: e.notes,
            active: !!e.is_active
        }));
    }

    // ===== Sync FROM API → localStorage =====
    async function syncFromAPI() {
        // Pull cars
        const carsRes = await apiCall('cars');
        if (carsRes.success) {
            const cars = transformCars(carsRes.data.cars);
            window._originalSetItem.call(localStorage, 'daqeeqa_cars_v2', JSON.stringify(cars));
        }

        // Pull finance entities
        const finRes = await apiCall('finance');
        if (finRes.success) {
            const banks = transformBanks(finRes.data.entities);
            window._originalSetItem.call(localStorage, 'daqeeqa_banks_policy_v1', JSON.stringify(banks));
        }

        // Pull settings
        const setRes = await apiCall('settings');
        if (setRes.success) {
            const settings = setRes.data.settings || {};

            if (settings.agent_info || settings.agent_name) {
                const agentInfo = {
                    name: settings.agent_name || '',
                    phone: settings.agent_phone || '',
                    whatsapp: settings.agent_whatsapp || '',
                    email: settings.agent_email || '',
                    address: settings.agent_address || '',
                    hours: settings.working_hours || '',
                    social: settings.social_links || {}
                };
                window._originalSetItem.call(localStorage, 'daqeeqa_agent_info_v1', JSON.stringify(agentInfo));
            }

            if (settings.docs) {
                window._originalSetItem.call(localStorage, 'daqeeqa_docs_v1', JSON.stringify(settings.docs));
            }
            if (settings.financing_offers) {
                window._originalSetItem.call(localStorage, 'daqeeqa_financing_v1', JSON.stringify(settings.financing_offers));
            }
            if (settings.policy) {
                window._originalSetItem.call(localStorage, 'daqeeqa_policy_v1', JSON.stringify(settings.policy));
            }
        }

        // Trigger storage event so the UI updates
        window.dispatchEvent(new Event('daqeeqa:synced'));
        console.log('[Daqeeqa] ✓ تم تحديث البيانات من السيرفر');
    }

    // ===== Sync TO API (when admin makes changes) =====
    const pendingSync = new Map();

    async function pushToAPI(key, value) {
        if (!isAuthenticated) return;

        const config = KEY_MAP[key];
        if (!config) return;

        try {
            const data = JSON.parse(value);

            if (key === 'daqeeqa_cars_v2') {
                await syncCarsToAPI(data);
            } else if (key === 'daqeeqa_banks_policy_v1') {
                await syncBanksToAPI(data);
            } else if (key === 'daqeeqa_agent_info_v1') {
                await apiCall('settings', { method: 'PUT', body: {
                    agent_name: data.name,
                    agent_phone: data.phone,
                    agent_whatsapp: data.whatsapp,
                    agent_email: data.email,
                    agent_address: data.address,
                    working_hours: data.hours,
                    social_links: data.social || {}
                }});
            } else if (config.settingKey) {
                await apiCall('settings', { method: 'PUT', body: { [config.settingKey]: data }});
            }
            console.log(`[Daqeeqa] ✓ تم حفظ ${key} في السيرفر`);
        } catch (err) {
            console.error(`[Daqeeqa] فشل حفظ ${key}:`, err);
        }
    }

    async function syncCarsToAPI(cars) {
        // ملاحظة: هذا تبسيط — لإدارة كاملة، استخدم API endpoints مباشرة
        // هنا فقط نزامن السيارات الجديدة أو المعدّلة
        for (const car of cars) {
            const body = {
                brand: car.brand,
                model: car.model,
                year: car.year,
                price: car.price,
                finance_price: car.financePrice,
                color: car.color,
                transmission: car.transmission || 'automatic',
                fuel_type: car.fuel,
                mileage: car.mileage || 0,
                description: car.description,
                specifications: car.specs || {},
                status: car.status || 'available',
                is_featured: !!car.featured
            };

            if (car.id && Number.isInteger(car.id)) {
                await apiCall('cars', { method: 'PUT', query: { id: car.id }, body });
            } else {
                await apiCall('cars', { method: 'POST', body });
            }
        }
    }

    async function syncBanksToAPI(banks) {
        for (const bank of banks) {
            const body = {
                name: bank.name,
                logo_url: bank.logo,
                contact_phone: bank.phone,
                notes: bank.notes,
                is_active: bank.active !== false ? 1 : 0
            };

            if (bank.id && Number.isInteger(bank.id)) {
                await apiCall('finance', { method: 'PUT', query: { id: bank.id }, body });
            } else {
                await apiCall('finance', { method: 'POST', body });
            }
        }
    }

    // ===== Intercept localStorage.setItem =====
    function interceptStorage() {
        window._originalSetItem = localStorage.setItem.bind(localStorage);

        localStorage.setItem = function(key, value) {
            window._originalSetItem(key, value);

            if (KEY_MAP[key]) {
                // Debounce: انتظر شوي قبل ما ترسل (في حال كان فيه تعديلات متتالية)
                if (pendingSync.has(key)) clearTimeout(pendingSync.get(key));
                pendingSync.set(key, setTimeout(() => {
                    pushToAPI(key, value);
                    pendingSync.delete(key);
                }, SYNC_DEBOUNCE));
            }
        };
    }

    // ===== Check Auth State =====
    async function checkAuth() {
        const res = await apiCall('auth', { query: { action: 'check' } });
        if (res.success && res.data.authenticated) {
            isAuthenticated = true;
            currentUser = res.data.user;
            console.log(`[Daqeeqa] مرحباً ${currentUser.full_name || currentUser.username}`);
        } else {
            isAuthenticated = false;
            currentUser = null;
        }
        return isAuthenticated;
    }

    // ===== Login Helper (Global) =====
    window.daqeeqaLogin = async function(username, password) {
        const res = await apiCall('auth', { method: 'POST', query: { action: 'login' }, body: { username, password } });
        if (res.success) {
            isAuthenticated = true;
            currentUser = res.data.user;
            await syncFromAPI();
            return { ok: true, user: currentUser };
        }
        return { ok: false, error: res.error?.message || 'فشل تسجيل الدخول' };
    };

    window.daqeeqaLogout = async function() {
        await apiCall('auth', { method: 'POST', query: { action: 'logout' } });
        isAuthenticated = false;
        currentUser = null;
        location.href = '/daqeeqa-car/login.html';
    };

    window.daqeeqaUser = () => currentUser;
    window.daqeeqaIsAdmin = () => isAuthenticated;
    window.daqeeqaSync = syncFromAPI;

    // ===== Detect Admin Page =====
    function isAdminPage() {
        return location.pathname.includes('admin');
    }

    // ===== Init =====
    async function init() {
        interceptStorage();
        await checkAuth();

        // إذا كنا في صفحة الأدمن وما مسجل دخول → حول إلى login
        if (isAdminPage() && !isAuthenticated) {
            if (!location.pathname.includes('login')) {
                location.href = '/daqeeqa-car/login.html?redirect=' + encodeURIComponent(location.pathname);
                return;
            }
        }

        await syncFromAPI();

        // Auto-refresh للوكيل (صفحة العملاء) كل 30 ثانية
        if (!isAdminPage()) {
            setInterval(syncFromAPI, POLL_INTERVAL);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
