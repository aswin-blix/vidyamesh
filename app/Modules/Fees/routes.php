<?php

use App\Modules\Fees\Http\Controllers\ChequeController;
use App\Modules\Fees\Http\Controllers\ClosingController;
use App\Modules\Fees\Http\Controllers\ConcessionController;
use App\Modules\Fees\Http\Controllers\CounterController;
use App\Modules\Fees\Http\Controllers\FeeHeadController;
use App\Modules\Fees\Http\Controllers\FeeStructureController;
use App\Modules\Fees\Http\Controllers\GatewayController;
use App\Modules\Fees\Http\Controllers\LateFeeRuleController;
use App\Modules\Fees\Http\Controllers\ReceiptController;
use App\Modules\Fees\Http\Controllers\StudentFeesController;
use Illuminate\Support\Facades\Route;

/*
| Fees' routes, served under /api/v1. The provider loads this file under `module:fees` (decision 80).
*/

Route::middleware(['tenant', 'auth:sanctum', 'member'])->prefix('fees')->name('fees.')->group(function () {
    // Fee groups and heads (decision 111).
    Route::get('/heads', [FeeHeadController::class, 'index'])->middleware('can:fees.setup.view')->name('heads');
    Route::middleware('can:fees.setup.manage')->group(function () {
        Route::post('/heads', [FeeHeadController::class, 'store'])->name('heads.store');
        Route::post('/heads/usual', [FeeHeadController::class, 'addUsual'])->name('heads.usual');
        Route::put('/heads/{head}', [FeeHeadController::class, 'update'])->name('heads.update');
        Route::post('/heads/{head}/archive', [FeeHeadController::class, 'archive'])->name('heads.archive');
        Route::post('/heads/{head}/restore', [FeeHeadController::class, 'restore'])->name('heads.restore');
        Route::put('/settings', [FeeHeadController::class, 'saveSettings'])->name('settings.save');
        Route::post('/groups', [FeeHeadController::class, 'storeGroup'])->name('groups.store');
        Route::put('/groups/{group}', [FeeHeadController::class, 'updateGroup'])->name('groups.update');
        Route::post('/groups/{group}/archive', [FeeHeadController::class, 'archiveGroup'])->name('groups.archive');
        Route::post('/groups/{group}/restore', [FeeHeadController::class, 'restoreGroup'])->name('groups.restore');
    });

    // Fee structures and their installments (decision 112).
    Route::middleware('can:fees.setup.view')->group(function () {
        Route::get('/structures', [FeeStructureController::class, 'index'])->name('structures');
        Route::get('/structures/{structure}', [FeeStructureController::class, 'show'])->name('structures.show');
    });
    Route::middleware('can:fees.setup.manage')->group(function () {
        Route::post('/structures', [FeeStructureController::class, 'store'])->name('structures.store');
        Route::put('/structures/{structure}', [FeeStructureController::class, 'update'])->name('structures.update');
        Route::post('/structures/{structure}/heads', [FeeStructureController::class, 'addHead'])->name('structures.heads.add');
        Route::delete('/structures/{structure}/heads/{head}', [FeeStructureController::class, 'removeHead'])->name('structures.heads.remove');
        Route::put('/structures/{structure}/items/{item}', [FeeStructureController::class, 'updateItem'])->name('structures.items.update');
        Route::delete('/structures/{structure}/items/{item}', [FeeStructureController::class, 'removeItem'])->name('structures.items.remove');
        Route::post('/structures/{structure}/approval', [FeeStructureController::class, 'askApproval'])->name('structures.approval');
        Route::post('/structures/{structure}/copy', [FeeStructureController::class, 'copy'])->name('structures.copy');
        Route::post('/structures/{structure}/revise', [FeeStructureController::class, 'revise'])->name('structures.revise');
        Route::post('/structures/{structure}/archive', [FeeStructureController::class, 'archive'])->name('structures.archive');
        Route::post('/structures/{structure}/restore', [FeeStructureController::class, 'restore'])->name('structures.restore');
    });

    // Each student's fees: plans, installments, optional heads (decision 113).
    Route::get('/students', [StudentFeesController::class, 'index'])->middleware('can:fees.plan.view')->name('students');
    Route::get('/students/{enrollment}', [StudentFeesController::class, 'show'])->middleware('can:fees.plan.view')->name('students.show');
    Route::put('/students/{enrollment}/options', [StudentFeesController::class, 'saveOption'])->middleware('can:fees.plan.manage')->name('students.options');

    // Concessions and their kinds; late fee rules (decision 114).
    Route::post('/students/{enrollment}/concessions', [StudentFeesController::class, 'giveConcession'])->middleware('can:fees.concession.request')->name('students.concessions');
    Route::post('/concessions/{concession}/end', [StudentFeesController::class, 'endConcession'])->middleware('can:fees.concession.request')->name('concessions.end');
    // Charges, late fees, waivers and write-offs (decision 117).
    Route::post('/students/{enrollment}/charges', [StudentFeesController::class, 'addCharge'])->middleware('can:fees.charge.create')->name('students.charges');
    Route::post('/dues/{demand}/cancel', [StudentFeesController::class, 'cancelCharge'])->middleware('can:fees.charge.create')->name('dues.cancel');
    Route::post('/dues/{demand}/waivers', [StudentFeesController::class, 'askWaiver'])->name('dues.waivers');
    Route::post('/late-fees/assess', [LateFeeRuleController::class, 'assess'])->middleware('can:fees.late_fee.assess')->name('late_fees.assess');
    Route::get('/concessions', [ConcessionController::class, 'index'])->middleware('can:fees.concession.view')->name('concessions');
    Route::get('/late-fee-rules', [LateFeeRuleController::class, 'index'])->middleware('can:fees.setup.view')->name('late_fees');
    Route::middleware('can:fees.setup.manage')->group(function () {
        Route::post('/concession-types', [ConcessionController::class, 'storeType'])->name('concession_types.store');
        Route::post('/concession-types/usual', [ConcessionController::class, 'addUsualTypes'])->name('concession_types.usual');
        Route::put('/concession-types/{type}', [ConcessionController::class, 'updateType'])->name('concession_types.update');
        Route::post('/concession-types/{type}/archive', [ConcessionController::class, 'archiveType'])->name('concession_types.archive');
        Route::post('/concession-types/{type}/restore', [ConcessionController::class, 'restoreType'])->name('concession_types.restore');
        Route::post('/late-fee-rules', [LateFeeRuleController::class, 'store'])->name('late_fees.store');
        Route::put('/late-fee-rules/{rule}', [LateFeeRuleController::class, 'update'])->name('late_fees.update');
        Route::post('/late-fee-rules/{rule}/archive', [LateFeeRuleController::class, 'archive'])->name('late_fees.archive');
        Route::post('/late-fee-rules/{rule}/restore', [LateFeeRuleController::class, 'restore'])->name('late_fees.restore');
    });

    // The fee counter and receipts (decision 120): taken in one's own open session.
    Route::middleware('can:fees.payment.collect')->prefix('counter')->name('counter.')->group(function () {
        Route::get('/', [CounterController::class, 'show'])->name('show');
        Route::post('/session', [CounterController::class, 'open'])->name('open');
        Route::post('/close', [CounterController::class, 'close'])->name('close');
        Route::get('/find', [CounterController::class, 'find'])->name('find');
        Route::get('/families/{student}', [CounterController::class, 'family'])->name('family');
        Route::post('/payments', [CounterController::class, 'collect'])->middleware('throttle:60,1')->name('collect');
    });
    // Every receipt with fees.receipt.view; one's own sessions' with fees.payment.collect.
    Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts');
    Route::get('/receipts/{receipt}/pdf', [ReceiptController::class, 'pdf'])->name('receipts.pdf');
    // Cancelling a receipt is asked and approved (decision 121); a receipt can be sent to the family again.
    Route::post('/receipts/{receipt}/cancellation', [ReceiptController::class, 'cancel'])->middleware('can:fees.receipt.cancel')->name('receipts.cancel');
    Route::post('/receipts/{receipt}/send', [ReceiptController::class, 'send'])->middleware('throttle:20,1')->name('receipts.send');

    // The cheque register (decision 122): every cheque with fees.cheque.view, one's own sessions' with fees.payment.collect.
    Route::get('/cheques', [ChequeController::class, 'index'])->name('cheques');
    Route::middleware('can:fees.cheque.manage')->group(function () {
        Route::post('/cheques/deposit', [ChequeController::class, 'deposit'])->name('cheques.deposit');
        Route::post('/cheques/{cheque}/clear', [ChequeController::class, 'clear'])->name('cheques.clear');
        Route::post('/cheques/{cheque}/bounce', [ChequeController::class, 'bounce'])->name('cheques.bounce');
    });

    // Day-end closing (decision 123): every session and the cash deposits with fees.closing.view, one's own sessions with fees.payment.collect.
    Route::get('/closing', [ClosingController::class, 'index'])->name('closing');
    Route::post('/cash-deposits', [ClosingController::class, 'deposit'])->middleware('can:fees.cash.deposit')->name('cash_deposits.store');

    // Online payments (decision 124): each legal entity's merchant account with the payment gateway.
    Route::middleware('can:fees.gateway.manage')->group(function () {
        Route::get('/gateway-accounts', [GatewayController::class, 'index'])->name('gateway_accounts');
        Route::post('/gateway-accounts', [GatewayController::class, 'connect'])->middleware('throttle:10,1')->name('gateway_accounts.connect');
        Route::post('/gateway-accounts/{account}/end', [GatewayController::class, 'end'])->name('gateway_accounts.end');
    });
});
