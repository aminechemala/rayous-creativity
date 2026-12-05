document.addEventListener('DOMContentLoaded', function() {
    const cartBadges = () => Array.from(document.querySelectorAll('#nav-cart-count, #mobile-cart-count, .cart-count'));

    const updateCartCount = (count) => {
        cartBadges().forEach(el => {
            el.textContent = count;
        });
    };

    const showToast = (message) => {
        const toastEl = document.getElementById('toast-notification');
        if (!toastEl) return;

        const toastBody = toastEl.querySelector('#toast-message');
        if (toastBody) {
            toastBody.textContent = message;
        }

        const toast = new bootstrap.Toast(toastEl);
        toast.show();
    };

    const setupScrollObserver = () => {
        const elements = document.querySelectorAll('.scroll-animate');
        if (!elements.length) return;

        const observerOptions = {
            root: null,
            rootMargin: '0px 0px -40px 0px',
            threshold: 0.08
        };

        const observer = new IntersectionObserver((entries, observerInstance) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observerInstance.unobserve(entry.target);
                }
            });
        }, observerOptions);

        elements.forEach(el => observer.observe(el));
    };

    const getCsrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    const getRequestUrl = (source) => {
        if (typeof source === 'string') {
            return source;
        }
        // Direct form element
        if (source instanceof HTMLFormElement) {
            // Prefer attribute (string), fallback to property if safe
            const attr = source.getAttribute('action');
            if (attr) return attr;
            try {
                if (typeof source.action === 'string' && !source.action.startsWith('[object')) return source.action;
            } catch (e) {}
            return '';
        }
        // Anchor element
        if (source instanceof HTMLAnchorElement) {
            return source.href || '';
        }
        // If element is an input/button inside a form, use its .form reference
        if (source instanceof HTMLButtonElement || source instanceof HTMLInputElement) {
            const f = source.form;
            if (!f) return '';
            const attr = f.getAttribute('action');
            if (attr) return attr;
            try {
                if (typeof f.action === 'string' && !f.action.startsWith('[object')) return f.action;
            } catch (e) {}
            return '';
        }
        // Fallback to closest form for other elements
        const form = source instanceof HTMLElement ? source.closest('form') : null;
        if (!form) return '';
        const attr = form.getAttribute('action');
        if (attr) return attr;
        try {
            if (typeof form.action === 'string' && !form.action.startsWith('[object')) return form.action;
        } catch (e) {}
        return '';
    };

    const buildRequestPayload = (source) => {
        const body = new URLSearchParams();
        if (source instanceof HTMLFormElement) {
            new FormData(source).forEach((value, key) => body.append(key, value));
        } else if (source instanceof HTMLAnchorElement) {
            const parsedUrl = new URL(source.href, window.location.href);
            parsedUrl.searchParams.forEach((value, key) => body.append(key, value));
        } else if ((source instanceof HTMLButtonElement || source instanceof HTMLInputElement) && source.form) {
            new FormData(source.form).forEach((value, key) => body.append(key, value));
        } else if (source instanceof HTMLElement && source.closest('form')) {
            new FormData(source.closest('form')).forEach((value, key) => body.append(key, value));
        } else if (typeof source === 'string') {
            const parsedUrl = new URL(source, window.location.href);
            parsedUrl.searchParams.forEach((value, key) => body.append(key, value));
        }
        return body;
    };

    const sendAjaxRequest = (source, callback, options = {}) => {
        const csrfToken = getCsrfToken();
        if (!csrfToken) {
            alert('Erreur de sécurité : token CSRF introuvable.');
            return;
        }

        const body = buildRequestPayload(source);
        if (!body.has('csrf_token')) {
            body.append('csrf_token', csrfToken);
        }

        let url = getRequestUrl(source);

        // Defensive fallback: sometimes form.action is shadowed by an
        // <input name="action"> and can become an object string like
        // "[object HTMLInputElement]". If so, try to resolve from the
        // source's form element and normalise to an absolute URL.
        if (!url || (typeof url === 'string' && url.startsWith('[object'))) {
            const formFallback = (source && source.form) ? source.form : (source instanceof HTMLElement ? source.closest('form') : null);
            if (formFallback) {
                url = formFallback.getAttribute('action') || '';
                console.warn('[cart.js] Fallback resolved form action:', url, 'from', formFallback);
            }
        }

        if (!url) {
            console.error('[cart.js] URL resolution failed for source:', source);
            alert('Erreur de sécurité : URL de requête introuvable.');
            return;
        }

        try {
            url = new URL(url, window.location.href).href;
        } catch (e) {
            console.warn('[cart.js] Could not normalise URL, using raw value:', url);
        }

        // If caller wants to force a specific action (toggle remove/add),
        // set both `cart_action` and `action` in the payload so server
        // honours it regardless of which param it reads.
        const forced = options.forceAction || null;
        if (forced) {
            body.set('cart_action', forced);
            body.set('action', forced);
        }

        console.debug('[cart.js] AJAX POST to', url, 'payload=', body.toString());

        fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            body
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                callback(data);
            } else if (data.status === 'error' && data.message) {
                alert(data.message);
            }
        })
        .catch(error => {
            console.error('Erreur AJAX :', error);
        });
    };

    const closeMobileMenu = () => {
        const menuMobile = document.getElementById('menuMobileCollapse');
        if (!menuMobile) return;

        const bsCollapse = bootstrap.Collapse.getOrCreateInstance(menuMobile, { toggle: false });
        bsCollapse.hide();
    };

    const handleFavoriteToggle = (btnFav) => {
        sendAjaxRequest(btnFav, function(data) {
            const iconEl = btnFav.querySelector('i');
            if (data.action === 'added') {
                btnFav.classList.remove('text-muted');
                btnFav.classList.add('text-danger');
                if (iconEl) {
                    iconEl.classList.remove('bi-heart');
                    iconEl.classList.add('bi-heart-fill');
                }
                btnFav.title = 'Retirer des favoris';
            } else {
                btnFav.classList.remove('text-danger');
                btnFav.classList.add('text-muted');
                if (iconEl) {
                    iconEl.classList.remove('bi-heart-fill');
                    iconEl.classList.add('bi-heart');
                }
                btnFav.title = 'Ajouter aux favoris';
            }

            const navFavCount = document.getElementById('nav-favorites-count');
            if (navFavCount && typeof data.favorites_count !== 'undefined') {
                navFavCount.textContent = data.favorites_count;
            }
        });
    };

    const handleAddToCart = (addToCartBtn) => {
        const iconElement = addToCartBtn.querySelector('i');
        const isCurrentlyInCart = addToCartBtn.classList.contains('text-danger') || (iconElement && iconElement.classList.contains('bi-bag-fill'));
        const desiredAction = isCurrentlyInCart ? 'remove' : 'add';

        sendAjaxRequest(addToCartBtn, function(data) {
            updateCartCount(typeof data.cart_items !== 'undefined' ? data.cart_items : data.cart_count);

            if (desiredAction === 'add') {
                addToCartBtn.classList.remove('text-muted');
                addToCartBtn.classList.add('text-danger');
                if (iconElement) {
                    iconElement.classList.remove('bi-bag', 'bi-bag-plus');
                    iconElement.classList.add('bi-bag-fill');
                }
                addToCartBtn.title = 'Dans le panier';
                if (data.message) showToast(data.message);
            } else {
                // remove
                addToCartBtn.classList.remove('text-danger');
                addToCartBtn.classList.add('text-muted');
                if (iconElement) {
                    iconElement.classList.remove('bi-bag-fill');
                    iconElement.classList.add('bi-bag');
                }
                addToCartBtn.title = 'Ajouter au panier';
                if (data.is_empty) {
                    // if cart emptied, optionally reload to show empty state
                    // but prefer to just update counts
                }
            }
        }, { forceAction: desiredAction });
    };

    const handleCartRemove = (removeBtn) => {
        if (!confirm('Voulez-vous vraiment supprimer cet article de votre panier ?')) {
            return;
        }

        sendAjaxRequest(removeBtn, function(data) {
            if (data.is_empty) {
                window.location.reload();
                return;
            }

            document.querySelectorAll(`.cart-item-row[data-id="${data.item_id}"]`).forEach(el => el.remove());
            document.querySelectorAll('.text-cart-total').forEach(el => {
                el.innerHTML = data.total_panier + ' <small class="fs-6 fw-semibold">DA</small>';
            });
            updateCartCount(typeof data.cart_items !== 'undefined' ? data.cart_items : data.cart_count);
        });
    };

    const handleQuantityUpdate = (qtyBtn) => {
        const productId = qtyBtn.getAttribute('data-id');
        const actionType = qtyBtn.getAttribute('data-action');
        const row = qtyBtn.closest('.cart-item-row');
        const input = row ? row.querySelector('.input-qty') : null;
        if (!input) return;

        const currentQty = parseInt(input.value, 10) || 1;
        const newQty = actionType === 'plus' ? currentQty + 1 : currentQty - 1;

        const url = `cart.php?action=update&id=${encodeURIComponent(productId)}&qty=${encodeURIComponent(newQty)}`;
        sendAjaxRequest(url, function(data) {
            if (data.is_empty || data.item_qty === 0) {
                window.location.reload();
                return;
            }

            document.querySelectorAll(`.cart-item-row[data-id="${productId}"] .input-qty`).forEach(inp => {
                inp.value = data.item_qty;
            });
            document.querySelectorAll(`.item-total-display[data-id="${productId}"]`).forEach(el => {
                el.textContent = data.item_total + ' DA';
            });
            document.querySelectorAll('.text-cart-total').forEach(el => {
                el.innerHTML = data.total_panier + ' <small class="fs-6 fw-semibold">DA</small>';
            });
            updateCartCount(typeof data.cart_items !== 'undefined' ? data.cart_items : data.cart_count);
        });
    };

    const handleCartClear = (clearBtn) => {
        if (!confirm('Voulez-vous vraiment vider tout votre panier ?')) {
            return;
        }

        sendAjaxRequest(clearBtn, function() {
            window.location.reload();
        });
    };

    document.body.addEventListener('click', function(event) {
        const target = event.target;

        const mobileLink = target.closest('#menuMobileCollapse a, #menuMobileCollapse button');
        if (mobileLink) {
            closeMobileMenu();
            return;
        }

        const btnFav = target.closest('.btn-favorite');
        if (btnFav) {
            event.preventDefault();
            handleFavoriteToggle(btnFav);
            return;
        }

        const addToCartBtn = target.closest('.btn-add-cart');
        if (addToCartBtn) {
            console.debug('[cart.js] add-to-cart click detected:', addToCartBtn);
            console.debug('[cart.js] add-to-cart form:', addToCartBtn.form || addToCartBtn.closest && addToCartBtn.closest('form'));
            event.preventDefault();
            handleAddToCart(addToCartBtn);
            return;
        }

        const removeBtn = target.closest('.btn-remove');
        if (removeBtn) {
            event.preventDefault();
            handleCartRemove(removeBtn);
            return;
        }

        const qtyBtn = target.closest('.btn-qty-update');
        if (qtyBtn) {
            event.preventDefault();
            handleQuantityUpdate(qtyBtn);
            return;
        }

        const clearBtn = target.closest('#btn-clear-cart');
        if (clearBtn) {
            event.preventDefault();
            handleCartClear(clearBtn);
            return;
        }
    });

    setupScrollObserver();
});
