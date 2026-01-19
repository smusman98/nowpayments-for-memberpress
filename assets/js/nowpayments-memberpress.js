/**
 * NOWPayments MemberPress Gateway JavaScript
 * Handles redirect to NOWPayments payment page after form submission
 */
(function($) {
    'use strict';

    // Helper function to check if NOWPayments is selected
    function isNowPaymentsForm($form) {
        var $selectedPaymentMethod = $form.find('input[name="mepr_payment_method"]:checked, input[type="hidden"][name="mepr_payment_method"]');
        var paymentMethodType = $selectedPaymentMethod.length ? $selectedPaymentMethod.attr('data-payment-method-type') : null;
        var $paymentMethodLabel = $selectedPaymentMethod.closest('label');
        var hasNowPaymentsClass = $paymentMethodLabel.hasClass('payment-option-nowpayments');
        
        if (paymentMethodType && (
            paymentMethodType.toLowerCase().indexOf('nowpayments') !== -1 ||
            paymentMethodType === 'NOWPayments'
        )) {
            return true;
        } else if (hasNowPaymentsClass) {
            return true;
        }
        return false;
    }

    // Intercept mepr-register-submit event and convert to AJAX
    $(document).on('mepr-register-submit', '#mepr_signup_form, .mepr-signup-form', function(e) {
        var $form = $(this);
        
        // Check if NOWPayments is selected
        if (!isNowPaymentsForm($form)) {
            return; // Let MemberPress handle it normally
        }
        
        // Prevent default form submission
        e.preventDefault();
        e.stopImmediatePropagation();
        e.stopPropagation();
        
        // Disable submit button to prevent double clicks
        var $submitBtn = $form.find('input[type="submit"], button[type="submit"], .mepr-submit');
        $submitBtn.prop('disabled', true);
        
        // Convert form submission to AJAX call
        var formData = new FormData($form[0]);
        
        // Also serialize the form to ensure all fields are captured
        var serialized = $form.serializeArray();
        serialized.forEach(function(item) {
            if (!formData.has(item.name)) {
                formData.append(item.name, item.value);
            }
        });
        
        // Use regular action (NOT _ajax)
        formData.set('action', 'mepr_process_signup_form');
        
        // Remove form submission flags
        formData.delete('mepr_process_signup_form');
        formData.delete('mepr_process_payment_form');
        
        // Get AJAX URL
        var ajaxUrl = null;
        if (typeof MeprI18n !== 'undefined' && MeprI18n.ajaxurl) {
            ajaxUrl = MeprI18n.ajaxurl;
        } else if (typeof ajaxurl !== 'undefined') {
            ajaxUrl = ajaxurl;
        } else {
            var siteUrl = window.location.origin;
            var wpAdminPath = '/wp-admin/admin-ajax.php';
            var pathMatch = window.location.pathname.match(/^(\/.+?)\/wp-content/);
            if (pathMatch) {
                wpAdminPath = pathMatch[1] + wpAdminPath;
            }
            ajaxUrl = siteUrl + wpAdminPath;
        }
        
        // Make AJAX call
        $.ajax({
            type: 'POST',
            url: ajaxUrl,
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json'
        })
        .done(function(response) {
            if (response && response.success && response.data) {
                var redirectUrl = typeof response.data === 'string' ? response.data : (response.data.redirect || null);
                
                if (redirectUrl && (
                    redirectUrl.indexOf('nowpayments.io') !== -1 ||
                    redirectUrl.indexOf('sandbox.nowpayments.io') !== -1 ||
                    redirectUrl.indexOf('nowpayments.com') !== -1
                )) {
                    window.location.href = redirectUrl;
                    return;
                }
            }
            // Reset flag if no redirect
            $submitBtn.prop('disabled', false);
        })
        .fail(function(jqXHR, textStatus, errorThrown) {
            // Reset flag on error
            $submitBtn.prop('disabled', false);
        });
        
        return false;
    });

    // Intercept at XMLHttpRequest level for earliest possible interception
    (function() {
        var originalOpen = XMLHttpRequest.prototype.open;
        var originalSend = XMLHttpRequest.prototype.send;

        XMLHttpRequest.prototype.open = function(method, url, async, user, password) {
            this._url = url;
            this._method = method;
            return originalOpen.apply(this, arguments);
        };

        XMLHttpRequest.prototype.send = function(data) {
            var self = this;
            
            // Check if this is a payment form Ajax call
            if (this._url && this._url.indexOf('admin-ajax.php') !== -1) {
                // Override onreadystatechange to intercept response
                var originalOnReadyStateChange = this.onreadystatechange;
                this.onreadystatechange = function() {
                    if (self.readyState === 4 && self.status === 200) {
                        try {
                            // Only try to parse if response looks like JSON
                            var responseText = self.responseText.trim();
                            if (responseText && responseText.charAt(0) === '{') {
                                var response = JSON.parse(responseText);
                                
                                if (response && response.success && response.data) {
                                    var redirectUrl = null;
                                    if (typeof response.data === 'string') {
                                        redirectUrl = response.data;
                                    } else if (response.data.redirect) {
                                        redirectUrl = response.data.redirect;
                                    } else if (response.data.redirect_url) {
                                        redirectUrl = response.data.redirect_url;
                                    }
                                    
                                    if (redirectUrl && (
                                        redirectUrl.indexOf('nowpayments.io') !== -1 ||
                                        redirectUrl.indexOf('sandbox.nowpayments.io') !== -1 ||
                                        redirectUrl.indexOf('nowpayments.com') !== -1
                                    )) {
                                        // Redirect immediately at XHR level
                                        window.location.replace(redirectUrl);
                                        return;
                                    }
                                }
                            }
                        } catch (e) {
                            // Silently ignore parse errors - jQuery will handle it
                        }
                    }
                    
                    if (originalOnReadyStateChange) {
                        originalOnReadyStateChange.apply(this, arguments);
                    }
                };
            }
            
            return originalSend.apply(this, arguments);
        };
    })();

    // Intercept ALL Ajax responses from admin-ajax.php
    $(document).ajaxSuccess(function(event, xhr, settings) {
        // Only process responses from admin-ajax.php
        if (!settings.url || settings.url.indexOf('admin-ajax.php') === -1) {
            return;
        }

        try {
            var response = xhr.responseJSON;
            
            // Check if response is successful and has data
            if (response && response.success && response.data) {
                var redirectUrl = null;
                
                // Handle different response formats
                if (typeof response.data === 'string') {
                    redirectUrl = response.data;
                } else if (response.data.redirect) {
                    redirectUrl = response.data.redirect;
                } else if (response.data.redirect_url) {
                    redirectUrl = response.data.redirect_url;
                }
                
                // Check if it's a NOWPayments URL
                if (redirectUrl) {
                    var isNowPaymentsUrl = (
                        redirectUrl.indexOf('nowpayments.io') !== -1 ||
                        redirectUrl.indexOf('sandbox.nowpayments.io') !== -1 ||
                        redirectUrl.indexOf('nowpayments.com') !== -1
                    );
                    
                    if (isNowPaymentsUrl) {
                        // Prevent MemberPress default redirect by stopping event propagation
                        event.stopImmediatePropagation();
                        event.stopPropagation();
                        event.preventDefault();
                        // Redirect immediately
                        window.location.replace(redirectUrl);
                        return false;
                    }
                }
            }
        } catch (e) {
            // Silently ignore errors
        }
    });

    // Also hook into jQuery Ajax directly for more reliable interception
    var originalAjax = $.ajax;
    $.ajax = function(options) {
        // Only intercept if it's going to admin-ajax.php
        if (options.url && options.url.indexOf('admin-ajax.php') !== -1) {
            var originalSuccess = options.success;
            
            // Override success callback
            options.success = function(data, textStatus, jqXHR) {
                // Check if this is a NOWPayments redirect response
                if (data && data.success && data.data) {
                    var redirectUrl = null;
                    
                    if (typeof data.data === 'string') {
                        redirectUrl = data.data;
                    } else if (data.data.redirect) {
                        redirectUrl = data.data.redirect;
                    } else if (data.data.redirect_url) {
                        redirectUrl = data.data.redirect_url;
                    }
                    
                    // Check if it's a NOWPayments URL
                    if (redirectUrl) {
                        var isNowPaymentsUrl = (
                            redirectUrl.indexOf('nowpayments.io') !== -1 ||
                            redirectUrl.indexOf('sandbox.nowpayments.io') !== -1 ||
                            redirectUrl.indexOf('nowpayments.com') !== -1
                        );
                        
                        if (isNowPaymentsUrl) {
                            // Prevent MemberPress default redirect by NOT calling original success
                            // Redirect immediately
                            window.location.replace(redirectUrl);
                            return false;
                        }
                    }
                }
                
                // Call original success if not redirecting
                if (originalSuccess) {
                    originalSuccess(data, textStatus, jqXHR);
                }
            };
            
            // Also override .done() if it's a promise-style call
            var ajaxPromise = originalAjax.call(this, options);
            if (ajaxPromise && typeof ajaxPromise.done === 'function') {
                var originalDoneMethod = ajaxPromise.done;
                ajaxPromise.done = function(callback) {
                    return originalDoneMethod.call(this, function(data, textStatus, jqXHR) {
                        // Check for redirect URL
                        if (data && data.success && data.data) {
                            var redirectUrl = null;
                            if (typeof data.data === 'string') {
                                redirectUrl = data.data;
                            } else if (data.data.redirect) {
                                redirectUrl = data.data.redirect;
                            } else if (data.data.redirect_url) {
                                redirectUrl = data.data.redirect_url;
                            }
                            
                            if (redirectUrl && (
                                redirectUrl.indexOf('nowpayments.io') !== -1 ||
                                redirectUrl.indexOf('sandbox.nowpayments.io') !== -1 ||
                                redirectUrl.indexOf('nowpayments.com') !== -1
                            )) {
                                // Redirect immediately
                                window.location.replace(redirectUrl);
                                return false;
                            }
                        }
                        
                        if (callback) {
                            callback(data, textStatus, jqXHR);
                        }
                    });
                };
            }
            
            return ajaxPromise;
        }
        
        // Call original $.ajax
        return originalAjax.call(this, options);
    };

})(jQuery);
