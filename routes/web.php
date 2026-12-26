<?php

use App\Http\Controllers\Admin\ComplainController;
use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\Admin\MaterialController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentModeController;
use App\Http\Controllers\Admin\ResultController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AI\AIController;
use App\Http\Controllers\AssessmentCronController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MockController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PopController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TestsController;
use App\Http\Controllers\UtilityTaskController;
use App\Http\Controllers\WaacspMembershipApplicationController;
use App\Http\Controllers\WalletController;
use App\Models\Transaction;
use Illuminate\Support\Facades\File;

Route::get('cron/run-utility-tasks', [UtilityTaskController::class, 'runTool']); // Certificate generation
Route::get('cron/process-assessment-attempts', [AssessmentCronController::class, 'processAttempts']);
Route::get('cron/send-error-notification', [UtilityTaskController::class, 'sendErrorNotification']);

Route:: get('cron/resolve-training-result', [UtilityTaskController::class, 'resolveTrainingResult']);
Route::get('utility/resolve-certificate-names', [UtilityTaskController::class, 'renameCertificatesWithSpaceInFilename']);
Route::get('utility/move-parent-programs-to-group', [UtilityTaskController::class, 'moveParentProgramsToGroup']);
Route::get('utility/move-programs-to-temp-transactions', [UtilityTaskController::class, 'moveProgramUserToTempTransactions']);
Route::get('utility/fix-temp-transactions-without-transid', [UtilityTaskController::class, 'fixTempTransactionsWithoutTransid']);
Route::get('utility/normalize-temp-transactions-program-ids', [UtilityTaskController::class, 'normalizeProgramIds']);


// Route::get('decode-materials', [MaterialController::class, 'decode']);

Route::get('/clear', function () {
    Artisan::call('cache:clear');
    Artisan::call('view:clear');
    Artisan::call('config:clear');
    echo "<p>Fully optimized.</p>";
});

Route::get('/reset', [FrontendController::class, 'reset'])->name('reset');
Route::get('/correcttransid', function () {
    $transactions = Transaction::whereNull('transid')->get();
    foreach ($transactions as $transaction) {
        $transaction->update([
            'transid' => $transaction->invoice_id,
        ]);
    }
});

Route::middleware(['web.access'])->group(function () {
    Auth::routes();
    Route::post('password/email', [ForgotPasswordController::class, 'submitForgetPasswordForm'])->name('password.email');
    Route::get('reset-password', [ResetPasswordController::class, 'resetPassword'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'processResetPassword'])->name('password.reset.process');
    
    Route::get('/register', function () {
        abort(403, 'Registration is unavailable. Please purchase a course first.');
    });
    // Guest users
    Route::middleware(['template'])->group(function () {
        Route::controller(FrontendController::class)->group(function () {
            Route::get('/', 'index')->name('welcome');
            Route::get('/packages', 'packages')->name('packages');
            
            Route::get('/thankyou', 'thankyou')->name('thankyou');
            Route::get('/trainingimage/{filename}', 'getfile')->name('trainingimage');
            Route::get('/trainings/{id?}', 'show')->name('trainings');
            Route::get('packages/{id?}', 'showPackages')->name('show.packages');
            
            Route::get('early-bird-trainings/{id?}', 'earlyBird')->name('earlybird.trainings');
            Route::get('early-bird-groups/{id?}', 'groupEarlyBird')->name('earlybird.groups');
            
            Route::post('/get-mode-payment-types', 'getModePaymentTypes');
            
            Route::get('verify-certificate', [CertificateController::class, 'verifyCertificate'])->name('verify.certificate');
        });
    
        Route::controller(PaymentController::class)->group(function () {
            Route::post('/checkout', 'checkout')->name('checkout');
            Route::post('/validate-coupon', 'validateCoupon');
            Route::post('/pay', 'redirectToGateway')->name('pay');
            Route::get('/payment/callback', 'handleGatewayCallback');
        });
    
        // Upload proof of payment (POP)
        Route::get('upload-proof-of-payment', [PopController::class, 'create'])->name('upload-proof-of-payment');
        Route::post('upload-proof-of-payment', [PopController::class, 'store'])->name('store-proof-of-payment');
        Route::get('/temp-destroy/{id}', [PopController::class, 'tempDestroy'])->name('temp.destroy');
    });
    
    //Get Booking form Link
    Route::get('bookingforms/{filename}', function($filename){
        $realpath = base_path() . '/uploads'. '/' .$filename;
        return $realpath;    
    });
    
    Route::get('uploads/certificate_previews/{filename}', function ($filename) {
        $realpath = base_path() . '/uploads' . '/' . $filename;
        return $realpath;
    });

    Route::get('download-certificate/{filename}', [CertificateController::class, 'download']);
    
    Route::get('uploads/{filename}', function ($filename) {
        $uploadsRoot = realpath(base_path('uploads'));
        if (!$uploadsRoot) {
            abort(404, 'File not found');
        }

        $requestedPath = ltrim(rawurldecode($filename), '/');
        $realpath = realpath($uploadsRoot . DIRECTORY_SEPARATOR . $requestedPath);

        // Older links pass a base64-encoded relative path; POP history links pass the path directly.
        if ((!$realpath || !is_file($realpath)) && ($decodedFilename = base64_decode($filename, true)) !== false) {
            $realpath = realpath($uploadsRoot . DIRECTORY_SEPARATOR . ltrim($decodedFilename, '/'));
        }

        if (!$uploadsRoot || !$realpath || !is_file($realpath) || !str_starts_with($realpath, $uploadsRoot . DIRECTORY_SEPARATOR)) {
            abort(404, 'File not found');
        }

        return response()->file($realpath, [
            'Content-Type' => File::mimeType($realpath),
        ]);
    })->where('filename', '.*');
    
    Route::get('/thanks', function() {
        return view('emails.thankyou');
    })->name('thankyou');
    
    // Auth routes
    Route::get('/impersonate/{id}', [ImpersonateController::class, 'index'])->name('impersonate')->middleware('impersonate');
    Route::get('/stopimpersonating', [ImpersonateController::class, 'stopImpersonate'])->name('stop.impersonate');
    
    Route::middleware(['auth', 'impersonate'])->group(function () {
        
        Route::get('ai-ask', [AIController::class, 'ask'])->name('ai.ask');

        Route::get('assessment-gradebook', [\App\Http\Controllers\AssessmentGradebookController::class, 'index'])->name('assessment.gradebook');
        Route::get('assessment-marking/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'marking'])->whereNumber('program')->whereNumber('participant')->name('assessment.marking');
        Route::post('assessment-marking/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'saveMarking'])->whereNumber('program')->whereNumber('participant')->name('assessment.marking.save');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/resits', [\App\Http\Controllers\AssessmentRecordController::class, 'authorizeResit'])->whereNumber('program')->whereNumber('participant')->name('assessment.resits.authorize');
        Route::post('assessment-records/{program}/{participant}/resits', [\App\Http\Controllers\AssessmentRecordController::class, 'authorizeResits'])->whereNumber('program')->whereNumber('participant')->name('assessment.resits.bulk-authorize');
        Route::post('assessment-records/{program}/{participant}/resits/revoke', [\App\Http\Controllers\AssessmentRecordController::class, 'revokeResits'])->whereNumber('program')->whereNumber('participant')->name('assessment.resits.bulk-revoke');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/resits/{grant}/revoke', [\App\Http\Controllers\AssessmentRecordController::class, 'revokeResit'])->whereNumber('program')->whereNumber('participant')->whereNumber('grant')->name('assessment.resits.revoke');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/score-selection', [\App\Http\Controllers\AssessmentRecordController::class, 'selectScore'])->whereNumber('program')->whereNumber('participant')->name('assessment.outcomes.select');
        Route::post('assessment-records/{program}/{participant}/{assessmentKey}/grade', [\App\Http\Controllers\AssessmentRecordController::class, 'grade'])->whereNumber('program')->whereNumber('participant')->name('assessment.records.grade');
        Route::get('assessment-records/{program}/{participant}', [\App\Http\Controllers\AssessmentRecordController::class, 'index'])->whereNumber('program')->whereNumber('participant')->name('assessment.records.index');
        Route::get('assessment-records/{program}/{participant}/{assessmentKey}', [\App\Http\Controllers\AssessmentRecordController::class, 'show'])->whereNumber('program')->whereNumber('participant')->name('assessment.records.show');
        Route::get('/dashboard', [HomeController::class, 'index'])->name('home');
        Route::post('/pay-with-account/{type}', [paymentController::class, 'payFromAccount'])->name('account.pay');
        Route::get('/home', [HomeController::class, 'index'])->name('home2');
        Route::get('waacsp-membership-application', [WaacspMembershipApplicationController::class, 'index'])->name('participants.waacsp-membership.index');
        Route::post('waacsp-membership-application', [WaacspMembershipApplicationController::class, 'store'])->name('participants.waacsp-membership.store');
        Route::get('certificate-payment/{program}', [\App\Http\Controllers\CertificatePaymentController::class, 'create'])->whereNumber('program')->name('participants.certificate-payment.create');
        Route::post('certificate-payment/{program}', [\App\Http\Controllers\CertificatePaymentController::class, 'store'])->whereNumber('program')->name('participants.certificate-payment.store');
        Route::post('assessment-start/{module}/{phase}', [\App\Http\Controllers\ParticipantAssessmentController::class, 'start'])->where('phase', 'pre|post')->whereNumber('module')->name('participant.attempt.start');
        Route::get('assessment-attempts/{attempt}', [\App\Http\Controllers\ParticipantAssessmentController::class, 'show'])->whereNumber('attempt')->name('participant.attempt.show');
        Route::post('assessment-attempts/{attempt}/answers', [\App\Http\Controllers\ParticipantAssessmentController::class, 'save'])->whereNumber('attempt')->name('participant.attempt.save');
        Route::post('assessment-attempts/{attempt}/submit', [\App\Http\Controllers\ParticipantAssessmentController::class, 'submit'])->whereNumber('attempt')->name('participant.attempt.submit');
        Route::post('assessment-attempts/{attempt}/expire', [\App\Http\Controllers\ParticipantAssessmentController::class, 'expire'])->whereNumber('attempt')->name('participant.attempt.expire');
        Route::get('tests', [TestsController::class, 'index'])->middleware(['programCheck'])->name('participants.tests.index');

        Route::get('tests/{test}', [TestsController::class, 'show'])->middleware(['programCheck'])->name('participants.tests.show');
        Route::post('tests', [TestsController::class, 'store'])->middleware(['programCheck'])->name('participants.tests.store');

        Route::get('mocks', [MockController::class, 'index'])->middleware(['programCheck'])->name('participants.mocks.index');
        Route::get('mocks/{mock}', [MockController::class, 'show'])->middleware(['programCheck'])->name('participants.mocks.show');
        Route::post('mocks', [MockController::class, 'store'])->middleware(['programCheck'])->name('participants.mocks.store');
        
        Route::get('/training/{p_id}', [HomeController::class, 'trainings'])->name('participant.trainings.show')->middleware(['programCheck']);
        Route::get('/my-wallet/{user_id}', [WalletController::class, 'participantWalletIndex'])->name('my.wallet');
        Route::post('/top-up-account/{type?}', [PaymentController::class, 'accountTopUp'])->name('account.topup');
        Route::get('/download-program-brochure/{p_id}', [HomeController::class, 'downloadProgramBrochure'])->name('download.program.brochure')->middleware(['programCheck']);
    
        Route::get('userresults', [TestsController::class, 'userresults'])->middleware(['programCheck'])->name('tests.results');
        Route::get('retake-test/{module}', [TestsController::class, 'retakeTest'])->middleware(['programCheck'])->name('user.retake.module.test');
    
        Route::get('userresultscomments/{id}', [TestsController::class, 'userResultComments'])->middleware(['programCheck'])->name('participants.tests.results.comment');
        Route::get('balance-checkout', [HomeController::class, 'balanceCheckout'])->name('balance.checkout')->middleware(['programCheck']);
    
        Route::get('training.instructor', [ProfileController::class, 'showFacilitator'])->middleware(['programCheck'])->name('training.instructor');
    
        Route::get('mockresults', [MockController::class, 'mockresults'])->middleware(['auth'])->name('mocks.results');
        Route::get('participant-profile/edit/{id}', [ProfileController::class, 'edit'])->name('participants.profiles.edit');
        Route::patch('participant-profile/edit/{id}', [ProfileController::class, 'update'])->name('participants.profiles.update');
    
        Route::get('selectfacilitator/{id}', [ProfileController::class, 'showFacilitator']);
        Route::POST('savefacilitator', [ProfileController::class, 'saveFacilitator'])->name('savefacilitator');
    
        Route::get('complains', [ComplainController::class, 'index'])->name('participants.complains.index');
        Route::get('complains/create', [ComplainController::class, 'create'])->name('participant.complains.create');
        Route::get('complains/edit/{complain}', [ComplainController::class, 'edit'])->name('participant.complains.edit');
        Route::post('complains/store', [ComplainController::class, 'store'])->name('participant.complains.store');
        Route::patch('complains/{complain}', [ComplainController::class, 'update'])->name('participant.complains.update');

        Route::get('crm-program-select/{p_id}', [ComplainController::class, 'getTrainingCrm'])->name('complain.program.select');
        Route::get('complainresolved/{complain}', [ComplainController::class, 'resolve'])->name('crm.resolved');
    
        Route::resource('users', UserController::class);
        Route::resource('payment-modes', PaymentModeController::class);
        // Route::resource('paymentmethod', PaymentMethodController::class);
        Route::get('users/redotest/{id}', [UserController::class, 'redotest'])->name('redotest');
        Route::post('users/redotest', [UserController::class, 'saveredotest'])->name('saveredotest');
        Route::get('users/stopredotest/{user_id}/{result_id}', [UserController::class, 'stopredotest'])->name('stopredotest');
        
        Route::middleware(['programCheck'])->group(function(){
            Route::get('participants-results-show/{result}', [ResultController::class,'show'])->name('participants.results.show');
            
            Route::get('postclassresults', [ResultController::class, 'posttest'])->name('posttest.results');
            Route::any('postclassresults/{id?}', [ResultController::class, 'getgrades'])->name('results.getgrades');
            Route::post('waacsp', [ResultController::class, 'verify'])->name('send.waacsp');
            
            Route::get('user/{id}', [ResultController::class, 'add'])->name('results.add');
            Route::get('certifications', [ResultController::class, 'certifications'])->name('certifications.index');
            Route::get('resultenable/{id}', [ResultController::class, 'enable'])->name('results.enable');
            Route::get('resultdisable/{id}', [ResultController::class, 'disable'])->name('results.disable');
        });

        
        Route::middleware(['programCheck'])->group(function () {
            Route::get('materials', [MaterialController::class, 'index'])->name('participants.materials.index');
    
            Route::controller(MaterialController::class)->group(function () {
                Route::get('studymaterials/{filename}/{p_id}', 'getfile')->name('participants.getmaterial');
                Route::get('program-material/{training}', 'getTrainingMaterials')->name('material.program.select');
            });
        });
        
        Route::controller(CertificateController::class)->group(function () {
            Route::get('participant-certificates', 'index')->name('participants.certificates.index');
            Route::post('regenerate-new-certificate/{certificate}', 'createRegenerationRequest')->name('participants.certificates.new.request');
        });

        Route::get('printreceipt/{id}', [AdminPaymentController::class, 'printReceipt'])->name('participants.payments.print');
        Route::get('payments', [AdminPaymentController::class, 'index'])->name('participants.payments.index');
    });
});
