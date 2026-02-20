<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
| -------------------------------------------------------------------------
| URI ROUTING
| -------------------------------------------------------------------------
| This file lets you re-map URI requests to specific controller functions.
|
| Typically there is a one-to-one relationship between a URL string
| and its corresponding controller class/method. The segments in a
| URL normally follow this pattern:
|
|	example.com/class/method/id/
|
| In some instances, however, you may want to remap this relationship
| so that a different class/function is called than the one
| corresponding to the URL.
|
| Please see the user guide for complete details:
|
|	https://codeigniter.com/userguide3/general/routing.html
|
| -------------------------------------------------------------------------
| RESERVED ROUTES
| -------------------------------------------------------------------------
|
| There are three reserved routes:
|
|	$route['default_controller'] = 'welcome';
|
| This route indicates which controller class should be loaded if the
| URI contains no data. In the above example, the "welcome" class
| would be loaded.
|
|	$route['404_override'] = 'errors/page_missing';
|
| This route will tell the Router which controller/method to use if those
| provided in the URL cannot be matched to a valid route.
|
|	$route['translate_uri_dashes'] = FALSE;
|
| This is not exactly a route, but allows you to automatically route
| controller and method names that contain dashes. '-' isn't a valid
| class or method name character, so it requires translation.
| When you set this option to TRUE, it will replace ALL dashes in the
| controller and method URI segments.
|
| Examples:	my-controller/index	-> my_controller/index
|		my-controller/my-method	-> my_controller/my_method
*/
$route['default_controller'] = 'welcome';
$route['404_override'] = '';
$route['translate_uri_dashes'] = FALSE;


// state routes
$route['dashboard/stats']['GET'] = 'Dashboard/get_stats';
$route['employee/stats'] = 'employee/stats';

// auth routes 
$route['login'] = "auth/login";
$route['auth/reset-password'] = 'auth/reset_password';
$route['google-auth'] = 'google_login/index';
$route['google-auth/callback'] = 'google_login/callback';


// profile route

$route['profile/update'] = "profiles/update";


// employee routes
$route['employees']['GET'] = 'employee/index';
$route['add/employees']['POST'] = 'employee/create';
$route['update/employees/(:num)']['PUT'] = 'employee/update/$1';
$route['delete/employees/(:num)']['DELETE'] = 'employee/delete/$1';

//SParkles route
$route['sparkles']['GET']        = 'sparkles/index';
$route['sparkles/(:num)']['GET'] = 'sparkles/view/$1';
$route['sparkles']['POST']       = 'sparkles/create';
$route['sparkles/(:num)']['PUT'] = 'sparkles/update/$1';
$route['sparkles/(:num)']['DELETE'] = 'sparkles/delete/$1';
$route['sparkles/update-all']['post'] = 'sparkles/update_all';
$route['sparkles/all-history'] = 'sparkles/all_history';


// colur matches 
$route['color-matches']['GET'] = 'color_matches/index';
$route['color-matches/create']['POST'] = 'color_matches/create';
$route['color-matches/update/(:num)']['PUT'] = 'color_matches/update/$1';
$route['color-matches/delete/(:num)']['DELETE'] = 'color_matches/delete/$1';
$route['color-matches/all-history'] = 'color_matches/all_history';

// Product Configs
$route['color-matches/product-configs']['GET'] = 'color_matches/product_configs';
$route['color-matches/product-configs/create']['POST'] = 'color_matches/create_product_config';
$route['color-matches/product-configs/update/(:num)']['PUT'] = 'color_matches/update_product_config/$1';
$route['color-matches/product-configs/delete/(:num)']['DELETE'] = 'color_matches/delete_product_config/$1';



// order routes 
// ORDER ROUTES (REST-style)
$route['orders']['POST'] = 'orders/create';
$route['orders']['GET']  = 'orders/index';

$route['orders/(:num)']['GET'] = 'orders/show/$1';
$route['orders/(:num)']['PUT'] = 'orders/update/$1';


// Payments
$route['orders/(:num)/payments']['GET'] = 'orders/get_payments/$1';
$route['orders/add-payment']['POST'] = 'orders/add_payment';

// Delivery date update
$route['orders/update_delivery_date/(:num)']['POST'] = 'orders/update_delivery_date/$1';

// Status update
$route['orders/update-status/(:num)']['POST'] = 'orders/update_status/$1';

// Upcoming orders
$route['orders/upcoming']['GET'] = 'orders/upcoming';

// Assigned orders
$route['orders/assigned_to_employee']['GET'] = 'orders/assigned_to_employee';

// Dispatch flow
$route['orders/(:num)/request_dispatch']['POST'] = 'orders/request_dispatch/$1';

$route['orders/(:num)/approve_dispatch/(:num)']['post'] = 'orders/approve_dispatch/$2';


$route['orders/(:num)/dispatch_history']['GET'] = 'orders/get_dispatch_history/$1';

// dispatch items route 
$route['dispatches']['GET'] = 'dispatches/index';
$route['dispatches']['POST'] = 'dispatches/store';
$route['dispatches/(:num)']['GET'] = 'dispatches/show/$1';
$route['orders/dispatchable']['GET'] = 'orders/dispatchable';
$route['orders/(:num)/dispatches'] = 'orders/dispatches/$1';



// factory routes 
$route['factory']['POST'] = 'factory/create';
$route['factories']['GET'] = 'factory/index';





$route['employee/notifications']['get'] = 'notifications/index';
$route['employee/notifications/(:num)/read']['post'] = 'notifications/read/$1';
$route['employee/notifications/mark_all_read'] = 'notifications/mark_all_read';


$route['export/completed-orders'] = 'export/completed_orders_grouped_csv';


             // GET - Admin

$route['factory_orders/(:num)/dispatches'] = 'dispatches/get_by_factory_order/$1';      // GET
$route['factory_orders/(:num)/dispatch-history'] = 'dispatches/get_history/$1';         // GET
$route['factory_orders/(:num)/remaining'] = 'dispatches/get_remaining/$1';              // GET


$route['dispatches/request'] = 'dispatches/create_request';           // POST - Employee
$route['dispatches/direct'] = 'dispatches/create_direct';             // POST - Admin
$route['dispatches/approve'] = 'dispatches/approve';                  // POST - Admin
$route['dispatches/reject'] = 'dispatches/reject';                    // POST - Admin
$route['dispatches/pending'] = 'dispatches/get_pending';   
$route['dispatches/approved'] = 'dispatches/approved'; 
$route['dispatches/restore-items']['post'] = 'Dispatches/restore_items';

          // GET - Admin

$route['factory_orders/(:num)/dispatches'] = 'dispatches/get_by_factory_order/$1';      // GET
$route['factory_orders/(:num)/dispatch-history'] = 'dispatches/get_history/$1';         // GET
$route['factory_orders/(:num)/remaining'] = 'dispatches/get_remaining/$1';              // GET


// Transport routes
$route['transports/my-orders'] = 'transports/my_orders';                              // GET
$route['transports/delivery/(:num)'] = 'transports/get_delivery/$1';                  // GET
$route['transports/generate-pdf'] = 'transports/generate_pdf';                        // POST
$route['transports/upload-signed-pdf'] = 'transports/upload_signed_pdf';              // POST
$route['transports/assign-officer'] = 'transports/assign_officer';                    // POST
$route['transports/ready-orders'] = 'transports/ready_orders';                        // GET
$route['transports/batch-items/(:num)/(:num)'] = 'transports/batch_items/$1/$2'; 
$route['transports/sync-batches']['post'] = 'transports/sync_batches';


$route['dashboard/overview']['GET'] = 'dashboard/overview';

// Export cron routes
$route['export_cron/export_completed_orders_grouped'] = 'export_cron/export_completed_orders_grouped';
