# Hotel Reservation System

A comprehensive hotel reservation system built with PHP and MySQL, featuring separate interfaces for customers, receptionists, and administrators.

## Features

### Customer Features
- **User Registration & Login**: Secure account creation and authentication
- **Room Browsing**: View available room types with images, descriptions, and pricing
- **Real-time Availability Check**: Search for available rooms by date and guest count
- **Online Booking**: Complete reservation process with room selection
- **Payment Processing**: Secure payment gateway with multiple payment methods
- **Booking Management**: View, modify, and cancel reservations
- **Profile Management**: Update personal information and change passwords

### Receptionist Features
- **Reception Dashboard**: Overview of daily operations and room status
- **Customer Management**: Search and manage customer accounts
- **Walk-in Bookings**: Create reservations for customers at the front desk
- **Room Status Monitoring**: Real-time room availability and status updates
- **Reservation Management**: Handle check-ins, check-outs, and booking modifications
- **Room Management**: Update room status and availability

### Admin Features
- **Admin Dashboard**: Comprehensive system overview with analytics
- **Staff Management**: Add, edit, and manage staff accounts
- **Customer Management**: Full customer database management
- **Room & Room Type Management**: Configure rooms, types, and pricing
- **Reservation Oversight**: Monitor and manage all reservations
- **Reports & Analytics**: Generate revenue and occupancy reports
- **System Configuration**: Manage overall system settings

## Technology Stack

- **Backend**: PHP 7.4+
- **Database**: MySQL 5.7+
- **Frontend**: HTML5, CSS3, JavaScript
- **Server**: Apache (XAMPP)
- **Architecture**: MVC Pattern with modular design

## Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- Apache Web Server
- XAMPP (recommended for local development)

## Installation

### 1. Clone or Download
```bash
git clone https://github.com/ank-p-turza/hotel-reservations-system-php
# or download and extract the ZIP file
```

### 2. Setup XAMPP
1. Install XAMPP from [https://www.apachefriends.org/](https://www.apachefriends.org/)
2. Start Apache and MySQL services from XAMPP Control Panel

### 3. Database Setup
1. Open phpMyAdmin (http://localhost/phpmyadmin)
2. Create a new database named `hotel_reservation`
3. Import the database schema (database/hotel_reservation.sql)

### 4. Configuration
1. Navigate to `config/database.php`
2. Update database credentials as needed:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'hotel_reservation');
```

### 5. File Placement
1. Copy the project folder to `C:\xampp\htdocs\`
2. Ensure the folder is named `hotel-reservation-system`

### 6. Access the Application
- Main Website: `http://localhost/hotel-reservation-system/`
- Admin Panel: `http://localhost/hotel-reservation-system/admin/`
- Reception Panel: `http://localhost/hotel-reservation-system/receptionist/`

## Default Login Credentials

### Admin Account
- Email: admin@hotel.com
- Password: admin123

### Receptionist Account
- Email: receptionist@hotel.com
- Password: reception123

*Note: Change these credentials after first login for security*

## Project Structure

```
hotel-reservation-system/
├── admin/                  # Admin panel files
│   ├── dashboard.php      # Admin dashboard
│   ├── customers.php      # Customer management
│   ├── staff.php         # Staff management
│   ├── rooms.php         # Room management
│   ├── reservations.php  # Reservation management
│   └── reports.php       # Analytics and reports
├── receptionist/          # Reception panel files
│   ├── dashboard.php     # Reception dashboard
│   ├── book-for-customer.php # Walk-in bookings
│   ├── manage-rooms.php  # Room status management
│   ├── reservations.php  # Reservation handling
│   ├── room-status.php   # Real-time room status
│   └── search-customer.php # Customer search
├── ajax/                 # AJAX endpoints
│   └── check_availability.php # Room availability checker
├── assets/               # Static assets
│   ├── css/             # Stylesheets
│   ├── js/              # JavaScript files
│   └── images/          # Images and media
├── config/              # Configuration files
│   └── database.php     # Database config and helper functions
├── includes/            # Shared components
│   └── layout.php       # Main layout template
├── index.php            # Homepage
├── login.php            # User authentication
├── register.php         # User registration
├── rooms.php            # Room catalog
├── booking.php          # Booking interface
├── payment.php          # Payment processing
├── my-bookings.php      # User's reservations
├── profile.php          # User profile management
└── README.md            # This file
```

## Database Schema

### Main Tables
- **users**: Customer, staff, and admin accounts
- **room_types**: Room categories with pricing and amenities
- **rooms**: Individual room inventory
- **reservations**: Booking records
- **payments**: Payment transaction logs

### Key Relationships
- Users can have multiple reservations
- Reservations link to specific rooms
- Rooms belong to room types
- Payments are associated with reservations

## Usage Guide

### For Customers
1. Register for a new account or login
2. Browse available rooms and amenities
3. Use the availability checker to find suitable rooms
4. Complete booking with payment information
5. Manage bookings through "My Bookings" section

### For Receptionists
1. Login with receptionist credentials
2. Use dashboard to monitor daily operations
3. Handle walk-in customers through booking interface
4. Update room status as needed
5. Assist with customer check-ins and check-outs

### For Administrators
1. Login with admin credentials
2. Monitor system performance through dashboard
3. Manage staff accounts and permissions
4. Configure room types and pricing
5. Generate reports for business insights

## Security Features

- **Password Hashing**: All passwords are securely hashed
- **SQL Injection Protection**: Prepared statements used throughout
- **XSS Prevention**: Input sanitization and output escaping
- **Session Management**: Secure session handling
- **Role-based Access Control**: Different permission levels
- **CSRF Protection**: Forms include security tokens

## API Endpoints

### AJAX Endpoints
- `POST /ajax/check_availability.php` - Check room availability
- `POST /receptionist/search-customer.php` - Search customer by email

## Customization

### Adding New Room Types
1. Access admin panel
2. Navigate to Room Management
3. Add new room type with details and pricing
4. Upload room images to `assets/images/`

### Modifying Styling
- Main styles: `assets/css/style.css`
- Colors and themes can be customized through CSS variables
- Responsive design supports mobile and desktop

### Payment Integration
- Current implementation includes basic payment processing
- Can be extended with real payment gateways (Stripe, PayPal, etc.)
- Payment methods are configurable through the interface

## Troubleshooting

### Common Issues

**Database Connection Error**
- Verify MySQL service is running
- Check database credentials in `config/database.php`
- Ensure database exists and is accessible

**Permission Denied**
- Check file permissions on the project directory
- Ensure Apache has read/write access

**Sessions Not Working**
- Verify session.save_path in PHP configuration
- Check if session_start() is called properly

**Images Not Loading**
- Verify image paths in `assets/images/`
- Check Apache configuration for static file serving

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Test thoroughly
5. Submit a pull request

## License

This project is licensed under the MIT License - see the LICENSE file for details.

## Support

For support and questions:
- Create an issue in the repository
- Contact the development team
- Check the documentation for common solutions

## Changelog

### Version 1.0.0
- Initial release with core functionality
- Customer booking system
- Admin and reception panels
- Payment processing
- Reporting system

---

**Grand Hotel Reservation System** - Streamlining hotel operations with modern technology.
