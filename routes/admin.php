<?php

use App\Errors\Controllers\ErrorLogFileController;
use App\Errors\Controllers\SystemLogController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CompanyUserController as AdminCompanyUserController;
use App\Http\Controllers\Admin\ComplainController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DetailsController;
use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\MaterialController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentModeController;
use App\Http\Controllers\Admin\PictureController;
use App\Http\Controllers\Admin\ProgramController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\ResultController;
use App\Http\Controllers\Admin\TeacherController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\GroupedProgramController;
use App\Http\Controllers\MockController;
use App\Http\Controllers\PopController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScoreSettingController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TestsController;
use App\Http\Controllers\UtilityTaskController;
use Illuminate\Support\Facades\Route;


Route::middleware(['admin.access'])->group(function () {
    Route::get('/', [AdminController::class, 'showLoginForm'])->name('admin.login');
    Route::get('/ad-login', [AdminController::class, 'showLoginForm'])->name('admin.login');
    Route::post('/admin-login', [AdminController::class, 'login'])->name('admin.login.post');
    Route::post('/admin-logout', [AdminController::class, 'logout'])->name('admin.logout');

    Route::get('impersonate-staff/{id}', [ImpersonateController::class, 'indexStaff'])->name('admin.impersonate')->middleware('impersonate.admin');
    Route::get('stopimpersonating-staff', [ImpersonateController::class, 'stopImpersonateFacilitator'])->name('stop.impersonate.admin');
    

    Route::middleware(['auth.admin', 'impersonate.admin', 'permission'])->group(function () {
        Route::get('certificate-payment-proofs', [\App\Http\Controllers\CertificatePaymentController::class, 'adminIndex'])->name('certificate.payment.proofs');
        Route::get('certificate-payment-proofs/{proof}/file', [\App\Http\Controllers\CertificatePaymentController::class, 'proofFile'])->whereNumber('proof')->name('certificate.payment.proofs.file');
        Route::post('certificate-payment-proofs/{proof}/review', [\App\Http\Controllers\CertificatePaymentController::class, 'review'])->whereNumber('proof')->name('certificate.payment.proofs.review');
        Route::get('waacsp-applications', [\App\Http\Controllers\WaacspMembershipApplicationController::class, 'adminIndex'])->name('admin.waacsp-applications.index');
        Route::post('waacsp-applications/test-connection', [\App\Http\Controllers\WaacspMembershipApplicationController::class, 'adminTestConnection'])->name('admin.waacsp-applications.test-connection');
        Route::post('waacsp-applications/{application}/resend', [\App\Http\Controllers\WaacspMembershipApplicationController::class, 'adminResend'])->whereNumber('application')->name('admin.waacsp-applications.resend');
        Route::get('email-logs', [\App\Http\Controllers\Admin\EmailLogController::class, 'index'])->name('admin.email-logs.index');
        Route::delete('email-logs', [\App\Http\Controllers\Admin\EmailLogController::class, 'clear'])->name('admin.email-logs.clear');
        Route::delete('email-logs/{emailLog}', [\App\Http\Controllers\Admin\EmailLogController::class, 'destroy'])->name('admin.email-logs.destroy');
        Route::get('email-logs/{emailLog}/edit', [\App\Http\Controllers\Admin\EmailLogController::class, 'edit'])->name('admin.email-logs.edit');
        Route::patch('email-logs/{emailLog}', [\App\Http\Controllers\Admin\EmailLogController::class, 'update'])->name('admin.email-logs.update');
        Route::post('email-logs/{emailLog}/resend', [\App\Http\Controllers\Admin\EmailLogController::class, 'resend'])->middleware('throttle:10,1')->name('admin.email-logs.resend');
        Route::get('assessment-gradebook', [\App\Http\Controllers\AssessmentGradebookController::class, 'index'])->name('admin.assessment.gradebook');
        Route::get('assessment-marking/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'marking'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.marking');
        Route::post('assessment-marking/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'saveMarking'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.marking.save');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/resits', [\App\Http\Controllers\AssessmentRecordController::class, 'authorizeResit'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.resits.authorize');
        Route::post('assessment-records/{program}/{participant}/resits', [\App\Http\Controllers\AssessmentRecordController::class, 'authorizeResits'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.resits.bulk-authorize');
        Route::post('assessment-records/{program}/{participant}/resits/revoke', [\App\Http\Controllers\AssessmentRecordController::class, 'revokeResits'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.resits.bulk-revoke');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/resits/{grant}/revoke', [\App\Http\Controllers\AssessmentRecordController::class, 'revokeResit'])->whereNumber('program')->whereNumber('participant')->whereNumber('grant')->name('admin.assessment.resits.revoke');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/score-selection', [\App\Http\Controllers\AssessmentRecordController::class, 'selectScore'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.outcomes.select');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/grade', [\App\Http\Controllers\AssessmentRecordController::class, 'grade'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.records.grade');
        Route::get('assessment-records/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'index'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.records.index');
        Route::get('assessment-records/{program}/{participant}/{assessmentKey}', [\App\Http\Controllers\AssessmentRecordController::class, 'show'])->whereNumber('program')->whereNumber('participant')->name('admin.assessment.records.show');
        Route::get('/dashboard', [AdminController::class, 'index'])->name('admin.home');
        Route::resource('users', UserController::class);
        Route::get('users/{id}/evidence', [UserController::class, 'evidence'])->name('users.evidence');
        Route::post('users/bulk-attach-programs', [UserController::class, 'bulkAttachPrograms'])
            ->name('users.bulk.attach.programs');

        Route::resource('teachers', TeacherController::class);
        Route::resource('companyuser', AdminCompanyUserController::class);
        Route::resource('coupon', CouponController::class);
        
        Route::get('fetch-coupon-from-resource', [CouponController::class, 'fetchCoupon'])->name('coupons.fetch');
        Route::get('teachers_students/{id}', [TeacherController::class, 'showStudents'])->name('teachers.students');
        Route::get('teachers_programs/{id}', [TeacherController::class, 'showPrograms'])->name('teachers.programs');
        Route::get('teachers_earnings/{id}', [TeacherController::class, 'showEarnings'])->name('teachers.earnings');
    

        Route::resource('payment-modes', PaymentModeController::class);
        Route::resource('currency', CurrencyController::class);

        Route::get('users/redotest/{id}', [UserController::class, 'redotest'])->name('redotest');
        Route::post('users/redotest', [UserController::class, 'saveredotest'])->name('saveredotest');
        Route::get('users/stopredotest/{user_id}/{result_id}', [UserController::class, 'stopredotest'])->name('stopredotest');
    

        //Send Mails
        Route::get('usermail', [UserController::class, 'mails'])->name('users.mail');
        Route::post('sendmail', [UserController::class, 'sendmail'])->name('user.sendmail');
    
    
        //Export Routes
        Route::namespace('Admin')->group(function () {
            Route::get('export/users', [UserController::class, 'export'])->name('user.export');
            Route::get('export/participantdetails/{id}', [ProgramController::class, 'exportdetails'])->name('program.detailsexport');
            //Show email history
            Route::get('updateemails/{id}', [UserController::class, 'emailHistory'])->name('updateemails.show');
        });

        Route::resource('pop', PopController::class);
        Route::get('/temp-destroy/{id}', [PopController::class, 'tempDestroy'])->name('temp.destroy');
        //View proofofpayment
        Route::get('view/pop/{filename}', [PopController::class, 'getfile']);
    
        Route::resource('settings', SettingsController::class);
        
        Route::resource('tests', TestsController::class)->middleware(['programCheck']);
        Route::resource('mocks', MockController::class)->middleware(['programCheck']);
    
        // Route::get('/training/{p_id}', [HomeController::class, 'trainings'])->name('trainings.show')->middleware(['programCheck']);
        // Route::get('/my-wallet/{user_id}', [WalletController::class, 'participantWalletIndex'])->name('my.wallet');
        // Route::post('/top-up-account/{type?}', [PaymentController::class, 'accountTopUp'])->name('account.topup');
        // Route::get('/download-program-brochure/{p_id}', [HomeController::class, 'downloadProgramBrochure'])->name('download.program.brochure')->middleware(['programCheck']);
        
        Route::get('blacklist', [SettingsController::class, 'blacklistIndex'])->name('blacklist.index');
        Route::post('blacklist', [SettingsController::class, 'blacklistStore'])->name('blacklist.store');
        Route::get('blacklist/create', [SettingsController::class, 'blacklistCreate'])->name('blacklist.create');
        Route::get('blacklist/{blacklist}/edit', [SettingsController::class, 'blacklistEdit'])->name('blacklist.edit');
        Route::patch('blacklist/{blacklist}', [SettingsController::class, 'blacklistUpdate'])->name('blacklist.update');
        Route::delete('blacklist/{blacklist}', [SettingsController::class, 'blacklistDestroy'])->name('blacklist.destroy');
        
        Route::get('pretestresults', [MockController::class, 'pretest'])->name('pretest.select')->middleware(['programCheck']);
        Route::post('pretestresults', [MockController::class, 'pretest'])->name('pretest.export')->middleware(['programCheck']);
        Route::any('pretestresults/{id}', [MockController::class, 'getgrades'])->name('mocks.getgrades')->middleware(['programCheck']);
        Route::get('mockuser/{uid}/module/{modid}', [MockController::class, 'grade'])->middleware(['programCheck'])->name('mocks.add');
        
        // Route::get('userresultscomments/{id}', [TestsController::class, 'userResultComments'])->middleware(['programCheck'])->name('tests.results.comment');
        // Route::get('balance-checkout', [HomeController::class, 'balanceCheckout'])->name('balance.checkout')->middleware(['programCheck']);
    
        Route::get('training.instructor', [ProfileController::class, 'showFacilitator'])->middleware(['programCheck'])->name('training.instructor');
    
        Route::get('mockresults', [MockController::class, 'mockresults'])->name('mocks.results');
        Route::resource('profiles', ProfileController::class);
        Route::resource('scoreSettings', ScoreSettingController::class);


        Route::get('selectfacilitator/{id}', [ProfileController::class, 'showFacilitator']);
        Route::POST('savefacilitator', [ProfileController::class, 'saveFacilitator'])->name('savefacilitator');

        Route::resource('complains', ComplainController::class);


        Route::get('crm-program-select/{p_id}', [ComplainController::class, 'getTrainingCrm'])->name('complain.program.select');
        Route::get('complainresolved/{complain}', [ComplainController::class, 'resolve'])->name('crm.resolved');
    
        
        Route::resource('teachers', TeacherController::class);
        Route::resource('companyuser', AdminCompanyUserController::class);
        
        Route::resource('coupon', CouponController::class);
        Route::get('teachers_students/{id}', [TeacherController::class, 'showStudents'])->name('teachers.students');
        Route::get('teachers_programs/{id}', [TeacherController::class, 'showPrograms'])->name('teachers.programs');
        Route::get('teachers_earnings/{id}', [TeacherController::class, 'showEarnings'])->name('teachers.earnings');
    
        Route::middleware(['programCheck'])->group(function () {
            Route::resource('results', ResultController::class);
            Route::delete('class-tests-destroy/{id}', [ResultController::class, 'destroyClassTests'])->name('classtests.results.destroy');
            Route::delete('crm-tests-destroy/{id}', [ResultController::class, 'destroyCrmTests'])->name('crmtests.results.destroy');
            Route::delete('roleplay-tests-destroy/{id}', [ResultController::class, 'destroyRoleplayTests'])->name('roleplaytests.results.destroy');
            Route::get('result-clear-duplicate/{program_id}', [ResultController::class, 'clearDuplicates'])->name('result.clear.duplicates');

            Route::get('postclassresults', [ResultController::class, 'posttest'])->name('posttest.results');
            Route::any('postclassresults/{id?}', [ResultController::class, 'getgrades'])->name('results.getgrades');
            Route::post('waacsp', [ResultController::class, 'verify'])->name('send.waacsp');
    
            Route::get('user/{id}', [ResultController::class, 'add'])->name('results.add');
            // Route::get('user/{uid?}/{pid?}', [ResultController::class, 'add'])->name('results.add');
            Route::get('certifications', [ResultController::class, 'certifications'])->name('certifications.index');
            Route::get('resultenable/{id}', [ResultController::class, 'enable'])->name('results.enable');
            Route::get('resultdisable/{id}', [ResultController::class, 'disable'])->name('results.disable');

            Route::get('certificate-enable/{id}', [CertificateController::class, 'enable'])->name('certificates.enable');
            Route::get('certificate-disable/{id}', [CertificateController::class, 'disable'])->name('certificates.disable');
        });
    
        // Programs Routes
    
        // Route::middleware(['signed'])->group(function () {
        Route::middleware(['programCheck'])->group(function () {
            Route::resource('programs', ProgramController::class);
            Route::resource('groupedprogram', GroupedProgramController::class);
            
            Route::get('group-participants-import/{p_id}/{source?}', [UserController::class,'importExport'])->name('group.import');
            
            Route::controller(ProgramController::class)->group(function () {
                Route::get('program-export-participants', 'exportParticipantsDataFromTraining')->name('programs.export.participants');
                Route::post('process-export-participants', 'processExportParticipantsDataFromTraining')->name('process.programs.export.participants');
                Route::post('training-clone/{training}', 'cloneTraining')->name('training.clone');
                Route::post('training-import-data/{training}', 'importDataFromTraining')->name('training.import.data');
                Route::post('programs/{program}/migrate-certificate-designer', 'migrateCertificateDesigner')->name('programs.certificate.migrate');

                Route::post('group-import-data/{training}/{source?}', 'importDataFromTraining')->name('group.import.data');

                Route::get('complainshow/{crm}', 'showcrm')->name('crm.show');
                Route::get('complainhide/{crm}', 'hidecrm')->name('crm.hide');
                Route::get('restore/{id}', 'restore')->name('programs.restore');
                Route::get('close/{id}', 'closeRegistration')->name('registration.close');
                Route::get('open/{id}', 'openRegistration')->name('registration.open');
                Route::get('password-reset/{id}', 'passwordReset')->name('admin.password.reset');
                Route::get('earlybirdopen/{id}', 'openEarlyBird')->name('earlybird.open');
                Route::get('earlybirdclose/{id}', 'closeEarlyBird')->name('earlybird.close');
            });
    
            Route::controller(UserController::class)->group(function () {
                Route::get('participantsimport/{p_id}', 'importExport')->middleware(['programCheck'])->name('training.import');
                Route::post('import-training-participant', 'import')->middleware(['programCheck'])->name('users.import.new');
                Route::get('download-bulk-user-sample/{filename}', 'downloadBulkSample')->middleware(['programCheck'])->name('user-bulk-sample');
            });
        });
    
        Route::controller(ProgramController::class)->group(function () {
            Route::get('trashed-programs', 'trashed')->name('programs.trashed');
        });
    
    
        // Locations Routes
        Route::resource('locations', LocationController::class);
    
        // Questions Routes
        Route::controller(QuestionController::class)->group(function () {
            Route::get('questions/all/{p_id}', 'add')->middleware(['programCheck'])->name('questions.add');
            Route::get('questionsimport-export/{p_id}', 'importExport')->middleware(['programCheck'])->name('questions.import.form');
            Route::get('importquestions', function () {
                $p_id = request('p_id');

                if (!empty($p_id)) {
                    return redirect()->route('questions.add', ['p_id' => $p_id]);
                }

                return back();
            })->middleware(['programCheck'])->name('questions.import.redirect');
            Route::post('import', 'import')->middleware(['programCheck']);
            Route::post('importquestions', 'import')->middleware(['programCheck'])->name('questions.import');

            // routes/web.php
            Route::post('bulk-delete-questions', 'bulkDelete')->name('questions.bulkDelete');
        });
    
        // Participants Routes
    
    
        // Modules Routes
        Route::resource('modules', ModuleController::class);
    
        Route::controller(ModuleController::class)->group(function () {
            Route::post('clonemodule', 'clone')->name('module.clone');
            Route::get('facilitatormodules/{p_id}', 'all')->name('facilitatormodules');
            Route::post('facilitatormodules/bulk-status', 'bulkStatus')->name('modules.bulk-status');
            Route::get('enablemodule/{id}', 'enablemodule')->name('modules.enable');
            Route::get('disablemodule/{id}', 'disablemodule')->name('modules.disable');
            Route::post('modules/{module}/questions', 'syncQuestions')->name('modules.questions.sync');
        });
    
        Route::resource('questions', QuestionController::class);
        // Route::resource('modules', ModuleController::class);
        Route::resource('programs', ProgramController::class);
    
        Route::middleware(['programCheck'])->group(function () {
            Route::resource('materials', MaterialController::class);
    
            Route::controller(MaterialController::class)->group(function () {
                Route::get('materialscreate/{p_id}', 'add')->name('creatematerials');
                // Route::get('facilitatormaterials/{p_id}', 'all')->name('facilitatormaterials');
                Route::post('cloneMaterial/{material_id}', 'clone')->name('material.clone');
                Route::post('materials/bulk-clone', 'bulkClone')->name('materials.bulk-clone');
                Route::post('materials/bulk-destroy', 'bulkDestroy')->name('materials.bulk-destroy');
                Route::get('studymaterials/{filename}/{p_id}', 'getfile')->name('getmaterial');
                Route::get('program-material/{training}', 'getTrainingMaterials')->name('material.program.select');
            });
        });
    
        Route::controller(CertificateController::class)->group(function () {
            Route::get('certificates', 'index')->name('certificates.index');
            Route::any('generate-auto-certificates/{program_id}', 'generateCertificates')->name('certificates.generate');
            Route::post('generate-certificate-preview/{program_id}', 'generateCertificatePreview')->name('certificates.preview');
            Route::get('certificates/create', 'create')->name('certificates.create');
            Route::post('certificates-modify', 'modify')->name('certificates.modify');
            Route::get('certificate/{filename}', 'getfile');
            Route::get('certificate-preview/{filename}', 'previewFile')->name('certificate.preview.file');
            Route::get('suser/{program_id}', 'selectUser')->name('program.select');
            Route::post('certificate/save', 'save')->name('certificates.save');
            Route::delete('certificates/{certificate}', 'destroy')->name('certificates.destroy');
            Route::get('certificate-status/{user_id}/{program_id}/{status}/{certificate_id}', 'certificateStatus')->name('certificate.status');
            Route::get('new-certificate-gen/{certificate_id}/{status}', 'newCertificateGeneration')->name('new.certificate.generation');
            Route::get('certificate-clear-duplicate/{program_id}', 'clearDuplicates')->name('certificate.clear.duplicates');
            
            Route::get('certificate-verification-logs', 'certificateVerificationLogs')->name('certificate.verification.logs');
            Route::get('truncate-verification-logs', 'truncateVerificationLogs')->name('truncate.verification.log');

            Route::get('certificate-regeneration-template', 'certificateRegenerationTemplates')->name('certificates.regeneration.templates');
            Route::post('preview-regenerated-certificate-settings', 'certificateRegenerationTemplatePreview')->name('generated-certificate.preview');
            Route::post('save-certificate-template', 'saveCertificateTemplate')->name('save.certificate.template');
            Route::delete('delete-certificate-template/{template}', 'deleteCertificateTemplate')->name('certificatetemplate.destroy');
            Route::post('update-certificate-template/{template}', 'updateCertificateTemplate')->name('update.certificate.template');
            Route::post('certificates/bulk-action', 'bulkAction')->name('certificates.bulk-action');

            Route::get('certificate-regeneration-requests', 'certificateRegenerationRequests')->name('certificates.regeneration.requests');
            Route::put('/certificate-requests/{id}', [CertificateController::class, 'updateGenerationRequestStatus'])
                ->name('certificate.requests.update');

            Route::post('admin-create-certificate-request', 'adminCreateRegenerationRequest')->name('admin.create.certificate.request');
            Route::get('/certificate-template/{id}', 'serveTemplate')
                ->name('certificate.template.serve');
        });
    
        //route for payments history
        Route::resource('payments', AdminPaymentController::class);
    
        Route::get('proof-history', [AdminPaymentController::class, 'proofOfPaymentHistory'])->name('proof.payment');
        Route::get('payment-history', [AdminPaymentController::class, 'paymentHistory'])->name('payments.history');
        Route::get('approve-wallet-transaction/{wallet_id}', [AdminPaymentController::class, 'approveWalletTransaction'])->name('approve.wallet.history');
        Route::get('delete-wallet-transaction/{wallet_id}', [AdminPaymentController::class, 'deleteWalletTransaction'])->name('delete.wallet.history');
        Route::get('printreceipt/{id}', [AdminPaymentController::class, 'printReceipt'])->name('payments.print');
        Route::get('downloadreceipt/{id}', [AdminPaymentController::class, 'downloadReceipt'])->name('payments.receipt.download');
    
        Route::resource('pictures', PictureController::class);
        Route::resource('details', DetailsController::class);
    
        Route::get('admin-remove-sub-program/{id}', [ProgramController::class, 'removeSubProgram']);
    });

    Route::controller(SystemLogController::class)->group(function(){
        Route::get('/errors', 'index')->name('admin.errors.index');
        Route::post('/errors/clear', 'clearDatabaseLogs')->name('admin.errors.clear');
        Route::get('/errors/recent', 'recentLogs')->name('admin.errors.recent'); 
        Route::get('/errors/recurring', 'recurringErrors')->name('admin.errors.recurring'); 
        Route::get('/delete-error/{id}', 'delete')->name('admin.error.delete'); 
    });

    Route::controller(ErrorLogFileController::class)->group(function(){

        Route::get('/error-log-files', 'index')
            ->name('admin.error-files.index');

        Route::get('/error-log-files/download/{file}', 'download')
            ->name('admin.error-files.download');

        Route::delete('/error-log-files/delete/{file}', 'delete')
            ->name('admin.error-files.delete');

        Route::post('/error-log-files/delete-all', 'deleteAll')
            ->name('admin.error-files.deleteAll');
    });

    Route::prefix('utility-cron-tasks')->name('admin.utility-cron-tasks.')->controller(UtilityTaskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{utilityCronTask}/retry', 'retry')->name('retry');
        Route::post('{utilityCronTask}/try-now', 'tryNow')->name('try-now');
        Route::post('{utilityCronTask}/mark-pending', 'markPending')->name('mark-pending');
        Route::delete('{utilityCronTask}', 'destroy')->name('destroy');
    });
});
