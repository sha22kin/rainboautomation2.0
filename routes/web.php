<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Welcome\WelcomeController;
use App\Http\Controllers\Customer\CustomerController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Cms\AuthController as CmsAuthController;
use App\Http\Controllers\Cms\ErpController;
use App\Http\Controllers\Admin\PostsController;
use App\Http\Controllers\Admin\MenusController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Student\StudentPortalController;
use App\Http\Controllers\Welcome\CertificateFinderController;

Route::get('/',[WelcomeController::class,'index'])->name('index');
Route::get('/about-us',[WelcomeController::class,'about'])->name('about');
Route::get('/services',[WelcomeController::class,'services'])->name('services');
Route::get('/solar-solution',[WelcomeController::class,'solar'])->name('solar');
Route::get('/training-academy',[WelcomeController::class,'training'])->name('training');
Route::get('/industrial-solution',[WelcomeController::class,'industrial'])->name('industrial');
Route::get('/contact-us',[WelcomeController::class,'contact'])->name('contact');
Route::get('/image-view',[WelcomeController::class,'imageView'])->name('imageView');
Route::get('/image/{template?}/{image?}',[WelcomeController::class,'imageView2'])->name('imageView2');
Route::get('/sitemap.xml',[WelcomeController::class,'siteMapXml'])->name('siteMapXml');
Route::get('/search',[WelcomeController::class,'search'])->name('search');
Route::post('/contact-mail',[WelcomeController::class,'contactMail'])->middleware('throttle:10,1')->name('contactMail');
Route::post('/course-inquiry',[WelcomeController::class,'courseInquiry'])->middleware('throttle:10,1')->name('courseInquiry');
Route::get('/find-certificate',[CertificateFinderController::class,'find'])->middleware('throttle:20,1')->name('certificates.find');
Route::get('/certificate/{serial}',[CertificateFinderController::class,'show'])->middleware('throttle:20,1')->where('serial','[A-Za-z0-9-]{8,20}')->name('certificates.show');
Route::post('/translate-texts',[WelcomeController::class,'translateTexts'])->middleware('throttle:30,1')->name('translateTexts');
Route::post('/subscribe',[WelcomeController::class,'subscribe'])->name('subscribe');
Route::get('/switch/{lang?}',[WelcomeController::class,'language'])->name('language');
Route::get('/geo/filter/{id}',[WelcomeController::class,'geo_filter'])->name('geo_filter');

Route::get('/service/category/{slug}',[WelcomeController::class,'serviceCategory'])->name('serviceCategory');
Route::get('/service/{slug}',[WelcomeController::class,'serviceView'])->name('serviceView');


Route::get('/blog/category/{slug}',[WelcomeController::class,'blogCategory'])->name('blogCategory');
Route::get('/blog/author/{id}/{slug}',[WelcomeController::class,'blogAuthor'])->name('blogAuthor');
Route::get('/blog/tag/{slug}',[WelcomeController::class,'blogTag'])->name('blogTag');
Route::get('/blog/archives/{slug}',[WelcomeController::class,'blogArchives'])->name('blogArchives');
Route::get('/blog/search',[WelcomeController::class,'blogSearch'])->name('blogSearch');
Route::get('/blog/{slug}',[WelcomeController::class,'blogView'])->name('blogView');
Route::post('/blog-comments/{slug}',[WelcomeController::class,'blogComments'])->name('blogComments');

//Auth Route Start

// Single sign in for the website and the CMS
Route::get('/admin-login',[CmsAuthController::class,'showLogin'])->middleware('guest')->name('login');
Route::post('/admin-login',[CmsAuthController::class,'login'])->middleware(['guest','throttle:10,1']);
Route::post('/log-out',[CmsAuthController::class,'logout'])->name('logout');
Route::get('/login',fn()=>redirect()->route('login'));

Route::any('/forgot-password',[AuthController::class,'forgotPassword'])->name('forgotPassword');
Route::get('/reset-password/{token}',[AuthController::class,'resetPassword'])->name('resetPassword');
Route::post('/reset-password-check',[AuthController::class,'resetPasswordCheck'])->name('resetPasswordCheck');
Route::any('/register',[AuthController::class,'register'])->name('register');

// Website student accounts (footer → Student Login / Register), own "student" guard
Route::group(['prefix'=>'student', 'as'=>'student.', 'controller'=>StudentPortalController::class], function(){
Route::get('/register','showRegister')->middleware('guest:student')->name('register');
Route::post('/register','register')->middleware(['guest:student','throttle:20,1']);
Route::get('/login','showLogin')->middleware('guest:student')->name('login');
Route::post('/login','login')->middleware(['guest:student','throttle:20,1']);
Route::get('/forgot-password','showForgot')->middleware('guest:student')->name('password.forgot');
Route::post('/forgot-password','sendResetLink')->middleware(['guest:student','throttle:5,1']);
Route::get('/reset-password/{token}','showReset')->middleware('guest:student')->name('password.reset');
Route::post('/reset-password','resetPassword')->middleware(['guest:student','throttle:10,1'])->name('password.update');
Route::post('/logout','logout')->middleware('auth:student')->name('logout');
Route::get('/profile','profile')->middleware('auth:student')->name('profile');
Route::get('/profile/edit','editProfile')->middleware('auth:student')->name('profile.edit');
Route::post('/profile/edit','updateProfile')->middleware(['auth:student','throttle:20,1']);
Route::post('/profile/photo/remove','removePhoto')->middleware(['auth:student','throttle:20,1'])->name('photo.remove');
Route::post('/profile/password','updatePassword')->middleware(['auth:student','throttle:10,1'])->name('password');
Route::get('/certificates/{id}','certificate')->middleware('auth:student')->whereNumber('id')->name('certificate');
Route::get('/courses/buy','buyCourse')->middleware('auth:student')->name('courses.buy');
Route::post('/courses/buy','storeCourseRequest')->middleware(['auth:student','throttle:10,1']);
Route::post('/courses/requests/{id}/cancel','cancelCourseRequest')->middleware(['auth:student','throttle:20,1'])->whereNumber('id')->name('courses.cancel');
});

// Training ERP (CMS design)
Route::group(['prefix'=>'admin', 'as'=>'erp.','middleware'=>['auth','role:admin','erp.access']], function(){
Route::get('/',[ErpController::class,'dashboard'])->name('dashboard');
Route::get('/reports',[ErpController::class,'reports'])->name('reports');
// Growth CRM (design file served as it is; its data API saves to the database)
Route::get('/crm',[\App\Http\Controllers\Cms\CrmController::class,'page'])->name('crm');
Route::get('/crm/app',[\App\Http\Controllers\Cms\CrmController::class,'app'])->name('crm.app');
Route::get('/crm/api/session',[\App\Http\Controllers\Cms\CrmController::class,'session'])->name('crm.session');
Route::get('/crm/api/state',[\App\Http\Controllers\Cms\CrmController::class,'state'])->name('crm.state');
Route::put('/crm/api/state',[\App\Http\Controllers\Cms\CrmController::class,'saveState'])->middleware('throttle:120,1')->name('crm.saveState');
Route::post('/crm/api/logout',[\App\Http\Controllers\Cms\CrmController::class,'logout'])->name('crm.logout');
Route::get('/crm/export/excel',[\App\Http\Controllers\Cms\CrmController::class,'excel'])->name('crm.excel');
Route::get('/marketing-crm',[\App\Http\Controllers\Cms\CrmController::class,'marketingPage'])->name('marketingCrm');
Route::get('/marketing-crm/app',[\App\Http\Controllers\Cms\CrmController::class,'marketingApp'])->name('marketingCrm.app');
Route::put('/marketing-crm/api/state',[\App\Http\Controllers\Cms\CrmController::class,'marketingSaveState'])->middleware('throttle:120,1')->name('marketingCrm.saveState');
Route::get('/settings',[ErpController::class,'settings'])->name('settings');
// Admin users and roles & permissions of the whole admin (App\Support\Access)
Route::get('/access',[\App\Http\Controllers\Cms\AccessController::class,'index'])->name('access');
Route::get('/access/users/create',[\App\Http\Controllers\Cms\AccessController::class,'createUser'])->name('access.users.create');
Route::post('/access/users',[\App\Http\Controllers\Cms\AccessController::class,'storeUser'])->middleware('throttle:30,1')->name('access.users.store');
Route::get('/access/users/{id}/edit',[\App\Http\Controllers\Cms\AccessController::class,'editUser'])->whereNumber('id')->name('access.users.edit');
Route::post('/access/users/{id}',[\App\Http\Controllers\Cms\AccessController::class,'updateUser'])->whereNumber('id')->middleware('throttle:30,1')->name('access.users.update');
Route::post('/access/users/{id}/delete',[\App\Http\Controllers\Cms\AccessController::class,'deleteUser'])->whereNumber('id')->name('access.users.delete');
Route::get('/access/roles/create',[\App\Http\Controllers\Cms\AccessController::class,'createRole'])->name('access.roles.create');
Route::post('/access/roles',[\App\Http\Controllers\Cms\AccessController::class,'storeRole'])->name('access.roles.store');
Route::get('/access/roles/{id}/edit',[\App\Http\Controllers\Cms\AccessController::class,'editRole'])->whereNumber('id')->name('access.roles.edit');
Route::post('/access/roles/{id}',[\App\Http\Controllers\Cms\AccessController::class,'updateRole'])->whereNumber('id')->name('access.roles.update');
Route::post('/access/roles/{id}/delete',[\App\Http\Controllers\Cms\AccessController::class,'deleteRole'])->whereNumber('id')->name('access.roles.delete');
Route::post('/settings',[ErpController::class,'saveSettings'])->name('saveSettings');
Route::post('/settings/reset',[ErpController::class,'resetData'])->name('resetData');
Route::get('/export/{kind}',[ErpController::class,'export'])->name('export');
Route::get('/export/{kind}/excel',[ErpController::class,'exportExcel'])->name('exportExcel');
Route::get('/print/{kind}',[ErpController::class,'print'])->name('print');
Route::post('/inquiries/{id}/status',[ErpController::class,'inquiryStatus'])->name('inquiryStatus');
Route::post('/courses/{id}/website',[ErpController::class,'courseWebsite'])->name('courseWebsite');
Route::get('/certificate-template',[ErpController::class,'certificateTemplate'])->name('certificate-template');
Route::post('/certificate-template',[ErpController::class,'saveCertificateTemplate'])->name('saveCertificateTemplate');
Route::post('/certificate-template/reset',[ErpController::class,'resetCertificateTemplate'])->name('resetCertificateTemplate');
Route::get('/certificates/{id}/print',[ErpController::class,'certificatePrint'])->name('certificatePrint');
Route::post('/batches/{id}/remove-day',[ErpController::class,'batchRemoveDay'])->name('batchRemoveDay');
Route::post('/records/{type}',[ErpController::class,'store'])->name('store');
Route::post('/records/{type}/{id}',[ErpController::class,'update'])->name('update');
Route::post('/records/{type}/{id}/delete',[ErpController::class,'destroy'])->name('destroy');
Route::get('/{kind}',[ErpController::class,'listing'])->where('kind','inquiries|courses|categories|students|batches|trainers|attendance|fees|expenses|labs|certificates')->name('listing');
});


// Admin Route Group Start

Route::group(['prefix'=>'admin/website', 'as'=>'admin.','middleware'=>['auth','role:admin','permission']], function(){

Route::get('/dashboard',[AdminController::class,'dashboard'])->name('dashboard');
Route::any('/my-profile',[AdminController::class,'myProfile'])->name('myProfile');

Route::get('/editor/{type}/{id}',[AdminController::class,'contentEditor'])->name('contentEditor');
Route::any('/editor-action/{action}/{id?}',[AdminController::class,'contentEditorAction'])->name('contentEditorAction');

// Medies Library Route
Route::get('/medies',[AdminController::class,'medies'])->name('medies');
Route::post('/medies-file-upload',[AdminController::class,'mediesFileUpload'])->name('mediesFileUpload');
Route::post('/medies/create',[AdminController::class,'mediesCreate'])->name('mediesCreate');
Route::match(['get','post'],'/medies/edit/{id}',[AdminController::class,'mediesEdit'])->name('mediesEdit');
Route::get('/medies/delete/{id}',[AdminController::class,'mediesDelete'])->name('mediesDelete');
// Medies Library Route End


//Page Management
Route::get('/pages',[AdminController::class,'pages'])->name('pages');
Route::any('/pages/{action}/{id?}',[AdminController::class,'pagesAction'])->name('pagesAction');
Route::match(['get','post'],'/contact-locations',[AdminController::class,'contactLocations'])->name('contactLocations');
Route::match(['get','post'],'/industrial-capabilities',[AdminController::class,'industrialCapabilities'])->name('industrialCapabilities');
Route::match(['get','post'],'/solar-solution',[AdminController::class,'solarSolution'])->name('solarSolution');
Route::match(['get','post'],'/services-page',[AdminController::class,'servicesPage'])->name('servicesPage');
Route::match(['get','post'],'/home-why-choose-us',[AdminController::class,'homeWhy'])->name('homeWhy');
Route::match(['get','post'],'/home-why-choose-us/{action}/{index?}',[AdminController::class,'homeWhyAction'])->name('homeWhyAction');
Route::match(['get','post'],'/solution-cards/{section}/{action}/{id?}',[AdminController::class,'solutionCardsAction'])->name('solutionCardsAction');
Route::match(['get','post'],'/solution-items/{section}/{list}/{action}/{index?}',[AdminController::class,'solutionItemsAction'])->name('solutionItemsAction');
Route::get('/training-courses',[AdminController::class,'trainingCourses'])->name('trainingCourses');
Route::match(['get','post'],'/training-page',[AdminController::class,'trainingPage'])->name('trainingPage');
Route::match(['get','post'],'/training-inquiries',[AdminController::class,'trainingInquiries'])->name('trainingInquiries');
Route::get('/student-accounts',[AdminController::class,'studentAccounts'])->name('studentAccounts');
Route::get('/student-accounts/{id}',[AdminController::class,'studentAccountsView'])->whereNumber('id')->name('studentAccountsView');
Route::post('/student-accounts/{action}/{id}',[AdminController::class,'studentAccountsAction'])->whereNumber('id')->name('studentAccountsAction');
Route::get('/course-requests',[AdminController::class,'courseRequests'])->name('courseRequests');
Route::post('/course-requests/{action}/{id}',[AdminController::class,'courseRequestsAction'])->where('action','approve|reject')->whereNumber('id')->name('courseRequestsAction');
Route::get('/training-inquiries/{action}/{id}',[AdminController::class,'trainingInquiriesAction'])->name('trainingInquiriesAction');
Route::any('/training-courses/{action}/{id?}',[AdminController::class,'trainingCoursesAction'])->name('trainingCoursesAction');
//Page Management End

// Posts Comments Route End
Route::get('/posts/comments/all',[PostsController::class,'postsCommentsAll'])->name('postsCommentsAll');
Route::get('/posts/comments/post/{id}',[PostsController::class,'postsComments'])->name('postsComments');
Route::any('/posts/comments/{action}/{id}',[PostsController::class,'postsCommentsAction'])->name('postsCommentsAction');
// Posts Comments Route End

// Posts Categories Route
Route::get('/posts/categories',[PostsController::class,'postsCategories'])->name('postsCategories');
Route::any('/posts/categories/{action}/{id?}',[PostsController::class,'postsCategoriesAction'])->name('postsCategoriesAction');
// Posts Categories Route End

// Posts Tags Route
Route::get('/posts/tags',[PostsController::class,'postsTags'])->name('postsTags');
Route::any('/posts/tags/{action}/{id?}',[PostsController::class,'postsTagsAction'])->name('postsTagsAction');
// Posts Tags Route End

// Posts Route
Route::get('/posts',[PostsController::class,'posts'])->name('posts');
Route::any('/posts/{action}/{id?}',[PostsController::class,'postsAction'])->name('postsAction');
// Posts Route End



// Services Categories Route
Route::get('/services/categories',[AdminController::class,'servicesCategories'])->name('servicesCategories');
Route::any('/services/categories/{action}/{id?}',[AdminController::class,'servicesCategoriesAction'])->name('servicesCategoriesAction');
// Services Categories Route End

//Services Management
Route::get('/services',[AdminController::class,'services'])->name('services');
Route::any('/services/{action}/{id?}',[AdminController::class,'servicesAction'])->name('servicesAction');
//Services Management End

// Posts Route
Route::get('/clients',[AdminController::class,'clients'])->name('clients');
Route::any('/clients/{action}/{id?}',[AdminController::class,'clientsAction'])->name('clientsAction');
// Posts Route End

// Brands Route
Route::get('/brands',[AdminController::class,'brands'])->name('brands');
Route::any('/brands/{action}/{id?}',[AdminController::class,'brandsAction'])->name('brandsAction');
// Brands Route End

// Slider Route
Route::get('/sliders',[AdminController::class,'sliders'])->name('sliders');
Route::any('/sliders/{action}/{id?}',[AdminController::class,'slidersAction'])->name('slidersAction');
Route::any('/sliders/slide/{action}/{id}',[AdminController::class,'slideAction'])->name('slideAction');
// Slider Route End

// Gallery Route
Route::get('/galleries',[AdminController::class,'galleries'])->name('galleries');
Route::any('/galleries/{action}/{id?}',[AdminController::class,'galleriesAction'])->name('galleriesAction');
// Gallery Route End


// Theme Route
Route::get('/theme-setting',[AdminController::class,'themeSetting'])->name('themeSetting');
// Theme Route End

// Menus Route
Route::get('/menus',[MenusController::class,'menus'])->name('menus');
Route::any('/menus/config/{action}/{id?}',[MenusController::class,'menusAction'])->name('menusAction');
Route::post('/menus/items/post/{id}',[MenusController::class,'menusItemsPost'])->name('menusItemsPost');
Route::any('/menus/items/{action}/{id}',[MenusController::class,'menusItemsAction'])->name('menusItemsAction');
// Menus Route End


//User Management
// Admin users and roles are managed in one place for the whole admin: Settings & Access (/admin/access)
Route::get('/users/admin/',fn()=>redirect()->route('erp.access'))->name('usersAdmin');
Route::any('/users/admin/{action}/{id?}',fn()=>redirect()->route('erp.access'))->name('usersAdminAction');

Route::get('/users/customer/',[AdminController::class,'usersCustomer'])->name('usersCustomer');
Route::any('/users/customer/{action}/{id?}',[AdminController::class,'usersCustomerAction'])->name('usersCustomerAction');

Route::get('/users/roles',fn()=>redirect(route('erp.access').'#roles'))->name('userRoles');
Route::any('/users/roles/{action}/{id?}',fn()=>redirect(route('erp.access').'#roles'))->name('userRoleAction');

Route::get('/subscribes',[AdminController::class,'subscribes'])->name('subscribes');



// Apps Setting
Route::get('/setting/{type}',[AdminController::class,'setting'])->name('setting');
Route::post('/setting/{type}/update',[AdminController::class,'settingUpdate'])->name('settingUpdate');

});

// Links of the former separate CMS (/website/...) now live under /admin/website/...
Route::get('/website/{path}',function($path){
  return redirect('/admin/website/'.$path.(request()->getQueryString() ? '?'.request()->getQueryString() : ''));
})->where('path','.*');

Route::get('/{slug}',[WelcomeController::class,'pageView'])->name('pageView');

//Customer Route Group Start

Route::group(['prefix'=>'customer', 'as'=>'customer.','middleware'=>['auth','role:customer']], function(){

Route::get('/dashboard',[CustomerController::class,'dashboard'])->name('dashboard');

});
