// Hotel Reservation System JavaScript

document.addEventListener('DOMContentLoaded', function() {
    // Initialize date inputs with today's date as minimum
    initializeDateInputs();
    
    // Initialize form validations
    initializeFormValidations();
    
    // Initialize room availability check
    initializeAvailabilityCheck();
    
    // Initialize mobile menu toggle
    initializeMobileMenu();
});

// Initialize date inputs
function initializeDateInputs() {
    const today = new Date().toISOString().split('T')[0];
    const checkInInput = document.getElementById('check_in_date');
    const checkOutInput = document.getElementById('check_out_date');
    
    if (checkInInput) {
        checkInInput.setAttribute('min', today);
        checkInInput.addEventListener('change', function() {
            if (checkOutInput) {
                const checkInDate = new Date(this.value);
                const nextDay = new Date(checkInDate);
                nextDay.setDate(checkInDate.getDate() + 1);
                checkOutInput.setAttribute('min', nextDay.toISOString().split('T')[0]);
                
                // Clear check-out date if it's before the new check-in date
                if (checkOutInput.value && new Date(checkOutInput.value) <= checkInDate) {
                    checkOutInput.value = '';
                }
            }
        });
    }
}

// Initialize form validations
function initializeFormValidations() {
    const forms = document.querySelectorAll('form[data-validate]');
    
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!validateForm(this)) {
                e.preventDefault();
            }
        });
    });
}

// Validate form
function validateForm(form) {
    let isValid = true;
    
    // Remove existing error messages
    const existingErrors = form.querySelectorAll('.error-message');
    existingErrors.forEach(error => error.remove());
    
    // Email validation
    const emailInputs = form.querySelectorAll('input[type="email"]');
    emailInputs.forEach(input => {
        if (!validateEmail(input.value)) {
            showFieldError(input, 'Please enter a valid email address');
            isValid = false;
        }
    });
    
    // Password validation
    const passwordInputs = form.querySelectorAll('input[type="password"]');
    if (passwordInputs.length > 0) {
        const password = passwordInputs[0].value;
        if (password.length < 6) {
            showFieldError(passwordInputs[0], 'Password must be at least 6 characters long');
            isValid = false;
        }
        
        // Confirm password validation
        if (passwordInputs.length > 1) {
            const confirmPassword = passwordInputs[1].value;
            if (password !== confirmPassword) {
                showFieldError(passwordInputs[1], 'Passwords do not match');
                isValid = false;
            }
        }
    }
    
    // Phone validation
    const phoneInputs = form.querySelectorAll('input[type="tel"]');
    phoneInputs.forEach(input => {
        if (input.value && !validatePhone(input.value)) {
            showFieldError(input, 'Please enter a valid phone number');
            isValid = false;
        }
    });
    
    // Date validation
    const checkInInput = form.querySelector('input[name="check_in_date"]');
    const checkOutInput = form.querySelector('input[name="check_out_date"]');
    
    if (checkInInput && checkOutInput) {
        const checkIn = new Date(checkInInput.value);
        const checkOut = new Date(checkOutInput.value);
        
        if (checkOut <= checkIn) {
            showFieldError(checkOutInput, 'Check-out date must be after check-in date');
            isValid = false;
        }
    }
    
    return isValid;
}

// Show field error
function showFieldError(field, message) {
    const errorDiv = document.createElement('div');
    errorDiv.className = 'error-message';
    errorDiv.style.color = '#e74c3c';
    errorDiv.style.fontSize = '0.9rem';
    errorDiv.style.marginTop = '0.5rem';
    errorDiv.textContent = message;
    
    field.parentNode.appendChild(errorDiv);
    field.style.borderColor = '#e74c3c';
    
    // Remove error styling on focus
    field.addEventListener('focus', function() {
        this.style.borderColor = '';
        const errorMsg = this.parentNode.querySelector('.error-message');
        if (errorMsg) {
            errorMsg.remove();
        }
    }, { once: true });
}

// Email validation
function validateEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// Phone validation
function validatePhone(phone) {
    const phoneRegex = /^[\+]?[(]?[\d\s\-\(\)]{10,}$/;
    return phoneRegex.test(phone);
}

// Initialize room availability check
function initializeAvailabilityCheck() {
    const searchForm = document.getElementById('availability-search');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
            checkAvailability();
        });
    }
}

// Check room availability
function checkAvailability() {
    const checkIn = document.getElementById('check_in_date').value;
    const checkOut = document.getElementById('check_out_date').value;
    const guests = document.getElementById('guests').value;
    
    if (!checkIn || !checkOut) {
        showAlert('Please select both check-in and check-out dates', 'error');
        return;
    }
    
    // Show loading
    const resultsContainer = document.getElementById('search-results');
    if (resultsContainer) {
        resultsContainer.innerHTML = '<div class="spinner"></div>';
    }
    
    // Make AJAX request
    fetch('ajax/check_availability.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `check_in_date=${checkIn}&check_out_date=${checkOut}&guests=${guests}`
    })
    .then(response => response.json())
    .then(data => {
        displayAvailabilityResults(data);
    })
    .catch(error => {
        console.error('Error:', error);
        showAlert('An error occurred while checking availability', 'error');
    });
}

// Display availability results
function displayAvailabilityResults(data) {
    const resultsContainer = document.getElementById('search-results');
    if (!resultsContainer) return;
    
    if (data.error) {
        resultsContainer.innerHTML = `<div class="alert alert-error">${data.error}</div>`;
        return;
    }
    
    if (data.rooms.length === 0) {
        resultsContainer.innerHTML = '<div class="alert alert-info">No rooms available for the selected dates.</div>';
        return;
    }
    
    let html = '<div class="rooms-grid">';
    data.rooms.forEach(room => {
        html += `
            <div class="room-card">
                <img src="${room.image_url || 'assets/images/default-room.jpg'}" alt="${room.name}">
                <div class="room-card-content">
                    <h3>${room.name}</h3>
                    <p>${room.description}</p>
                    <div class="room-price">${formatCurrency(room.base_price)}/night</div>
                    <div class="room-amenities">
                        ${room.amenities.split(',').map(amenity => `<span class="amenity-tag">${amenity.trim()}</span>`).join('')}
                    </div>
                    <p><strong>Max Occupancy:</strong> ${room.max_occupancy} guests</p>
                    <p><strong>Total Cost:</strong> ${formatCurrency(room.total_cost)} (${data.nights} nights)</p>
                    <a href="booking.php?room_type=${room.id}&check_in=${data.check_in}&check_out=${data.check_out}&guests=${data.guests}" class="btn">Book Now</a>
                </div>
            </div>
        `;
    });
    html += '</div>';
    
    resultsContainer.innerHTML = html;
}

// Format currency
function formatCurrency(amount) {
    return '$' + parseFloat(amount).toFixed(2);
}

// Show alert message
function showAlert(message, type = 'info') {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type}`;
    alertDiv.textContent = message;
    
    const container = document.querySelector('.container') || document.body;
    container.insertBefore(alertDiv, container.firstChild);
    
    // Auto-hide after 5 seconds
    setTimeout(() => {
        alertDiv.remove();
    }, 5000);
}

// Initialize mobile menu
function initializeMobileMenu() {
    const menuToggle = document.getElementById('mobile-menu-toggle');
    const navMenu = document.querySelector('.nav-menu');
    
    if (menuToggle && navMenu) {
        menuToggle.addEventListener('click', function() {
            navMenu.classList.toggle('active');
        });
    }
}

// Smooth scrolling for anchor links
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    });
});

// Form auto-save for booking forms
function autoSaveForm() {
    const forms = document.querySelectorAll('form[data-autosave]');
    
    forms.forEach(form => {
        const inputs = form.querySelectorAll('input, select, textarea');
        
        inputs.forEach(input => {
            // Load saved data
            const savedValue = localStorage.getItem(`form_${form.id}_${input.name}`);
            if (savedValue && input.type !== 'password') {
                input.value = savedValue;
            }
            
            // Save on change
            input.addEventListener('change', function() {
                if (this.type !== 'password') {
                    localStorage.setItem(`form_${form.id}_${this.name}`, this.value);
                }
            });
        });
        
        // Clear saved data on successful submit
        form.addEventListener('submit', function() {
            inputs.forEach(input => {
                localStorage.removeItem(`form_${form.id}_${input.name}`);
            });
        });
    });
}

// Initialize auto-save
autoSaveForm();

// Calendar picker enhancement
function enhanceCalendarPickers() {
    const dateInputs = document.querySelectorAll('input[type="date"]');
    
    dateInputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.showPicker && this.showPicker();
        });
    });
}

enhanceCalendarPickers();
