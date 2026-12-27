<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashAdvanceController;
use App\Http\Controllers\Api\ChoreController;
use App\Http\Controllers\Api\CronController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FixedBillController;
use App\Http\Controllers\Api\GroceryController;
use App\Http\Controllers\Api\LeaveController;
use App\Http\Controllers\Api\MealPollController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\MonthlyPoolController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoomRuleController;
use App\Http\Controllers\Api\TiffinPlanController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login']);
Route::post('cron/run', [CronController::class, 'run'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {

    Route::prefix('auth')->group(function () {
        Route::get('user', [AuthController::class, 'user']);
        Route::post('logout', [AuthController::class, 'logout']);
    });

    Route::post('dashboard', [DashboardController::class, 'index']);

    Route::prefix('members')->group(function () {
        Route::post('/', [MemberController::class, 'index']);
        Route::post('store', [MemberController::class, 'store']);
        Route::post('details/{id}', [MemberController::class, 'show']);
        Route::post('update/{id}', [MemberController::class, 'update']);
        Route::post('delete/{id}', [MemberController::class, 'destroy']);
        Route::post('{id}/toggle-status', [MemberController::class, 'toggleStatus']);
    });

    Route::prefix('monthly-pools')->group(function () {
        Route::post('/', [MonthlyPoolController::class, 'index']);
        Route::post('store', [MonthlyPoolController::class, 'store']);
        Route::post('details/{id}', [MonthlyPoolController::class, 'show']);
        Route::post('update/{id}', [MonthlyPoolController::class, 'update']);
        Route::post('{id}/close', [MonthlyPoolController::class, 'closePool']);
        Route::post('delete/{id}', [MonthlyPoolController::class, 'destroy']);
        Route::post('contributions/{contributionId}/payment', [MonthlyPoolController::class, 'recordPayment']);
        Route::post('contributions/{contributionId}/whatsapp-reminder', [MonthlyPoolController::class, 'whatsappReminder']);
    });

    Route::prefix('cash-advances')->group(function () {
        Route::post('/', [CashAdvanceController::class, 'index']);
        Route::post('store', [CashAdvanceController::class, 'store']);
        Route::post('details/{id}', [CashAdvanceController::class, 'show']);
        Route::post('update/{id}', [CashAdvanceController::class, 'update']);
        Route::post('{id}/settle', [CashAdvanceController::class, 'settle']);
        Route::post('delete/{id}', [CashAdvanceController::class, 'destroy']);
    });

    Route::prefix('expenses')->group(function () {
        Route::post('categories', [ExpenseController::class, 'categories']);
        Route::post('categories/store', [ExpenseController::class, 'storeCategory']);
        Route::post('categories/update/{id}', [ExpenseController::class, 'updateCategory']);
        Route::post('categories/delete/{id}', [ExpenseController::class, 'destroyCategory']);
        Route::post('/', [ExpenseController::class, 'index']);
        Route::post('store', [ExpenseController::class, 'store']);
        Route::post('details/{id}', [ExpenseController::class, 'show']);
        Route::post('update/{id}', [ExpenseController::class, 'update']);
        Route::post('delete/{id}', [ExpenseController::class, 'destroy']);
    });

    Route::prefix('meal-polls')->group(function () {
        Route::post('/', [MealPollController::class, 'index']);
        Route::post('vote', [MealPollController::class, 'vote']);
        Route::post('override', [MealPollController::class, 'override']);
        Route::post('lock', [MealPollController::class, 'lock']);
        Route::post('cook-summary', [MealPollController::class, 'cookSummary']);
        Route::post('delete/{id}', [MealPollController::class, 'destroy']);
    });

    Route::prefix('tiffin-plans')->group(function () {
        Route::post('/', [TiffinPlanController::class, 'index']);
        Route::post('store', [TiffinPlanController::class, 'savePlan']);
        Route::post('order', [TiffinPlanController::class, 'order']);
        Route::post('override-order', [TiffinPlanController::class, 'overrideOrder']);
        Route::post('{id}/soaked', [TiffinPlanController::class, 'markSoaked']);
        Route::post('lock', [TiffinPlanController::class, 'lock']);
        Route::post('delete/{id}', [TiffinPlanController::class, 'destroy']);
    });

    Route::prefix('notifications')->group(function () {
        Route::post('/', [NotificationController::class, 'index']);
        Route::post('{id}/read', [NotificationController::class, 'markRead']);
        Route::post('read-all', [NotificationController::class, 'markAllRead']);
        Route::post('fcm-token', [NotificationController::class, 'saveFcmToken']);
        Route::post('fcm-token/remove', [NotificationController::class, 'removeFcmToken']);
    });

    Route::prefix('chores')->group(function () {
        Route::post('/', [ChoreController::class, 'index']);
        Route::post('master', [ChoreController::class, 'masterIndex']);
        Route::post('master/store', [ChoreController::class, 'storeChore']);
        Route::post('master/seed-defaults', [ChoreController::class, 'seedDefaults']);
        Route::post('master/update/{id}', [ChoreController::class, 'updateChore']);
        Route::post('master/delete/{id}', [ChoreController::class, 'destroyChore']);
        Route::post('rotate', [ChoreController::class, 'rotate']);
        Route::post('logs/{id}/done', [ChoreController::class, 'markDone']);
        Route::post('logs/{id}/override', [ChoreController::class, 'overrideLog']);
        Route::post('logs/{id}/swap', [ChoreController::class, 'requestSwap']);
        Route::post('swaps', [ChoreController::class, 'swaps']);
        Route::post('swaps/{id}/accept', [ChoreController::class, 'acceptSwap']);
        Route::post('swaps/{id}/reject', [ChoreController::class, 'rejectSwap']);
        Route::post('swaps/delete/{id}', [ChoreController::class, 'cancelSwap']);
        Route::post('penalties', [ChoreController::class, 'penalties']);
        Route::post('penalties/{id}/settle', [ChoreController::class, 'settlePenalty']);
        Route::post('common-fund', [ChoreController::class, 'commonFund']);
        Route::post('common-fund/store', [ChoreController::class, 'storeCommonFundSpend']);
    });

    Route::prefix('fixed-bills')->group(function () {
        Route::post('/', [FixedBillController::class, 'index']);
        Route::post('templates', [FixedBillController::class, 'templates']);
        Route::post('templates/store', [FixedBillController::class, 'storeTemplate']);
        Route::post('templates/seed-defaults', [FixedBillController::class, 'seedDefaultTemplates']);
        Route::post('templates/update/{id}', [FixedBillController::class, 'updateTemplate']);
        Route::post('templates/delete/{id}', [FixedBillController::class, 'destroyTemplate']);
        Route::post('generate-monthly', [FixedBillController::class, 'generateMonthly']);
        Route::post('store', [FixedBillController::class, 'store']);
        Route::post('details/{id}', [FixedBillController::class, 'show']);
        Route::post('update/{id}', [FixedBillController::class, 'update']);
        Route::post('{id}/pay', [FixedBillController::class, 'pay']);
        Route::post('delete/{id}', [FixedBillController::class, 'destroy']);
        Route::post('shares/{shareId}/payment', [FixedBillController::class, 'recordSharePayment']);
        Route::post('shares/{shareId}/whatsapp-reminder', [FixedBillController::class, 'whatsappReminder']);
    });

    Route::prefix('grocery')->group(function () {
        Route::post('/', [GroceryController::class, 'index']);
        Route::post('whatsapp-list', [GroceryController::class, 'whatsappList']);
        Route::post('seed-defaults', [GroceryController::class, 'seedDefaults']);
        Route::post('mark-bought', [GroceryController::class, 'markBought']);
        Route::post('store', [GroceryController::class, 'store']);
        Route::post('details/{id}', [GroceryController::class, 'show']);
        Route::post('update/{id}', [GroceryController::class, 'update']);
        Route::post('{id}/stock-status', [GroceryController::class, 'updateStockStatus']);
        Route::post('delete/{id}', [GroceryController::class, 'destroy']);
    });

    Route::prefix('leaves')->group(function () {
        Route::post('/', [LeaveController::class, 'index']);
        Route::post('calendar', [LeaveController::class, 'calendar']);
        Route::post('away-users', [LeaveController::class, 'awayUsers']);
        Route::post('store', [LeaveController::class, 'store']);
        Route::post('update/{id}', [LeaveController::class, 'update']);
        Route::post('{id}/cancel', [LeaveController::class, 'cancel']);
        Route::post('{id}/approve', [LeaveController::class, 'approve']);
        Route::post('{id}/reject', [LeaveController::class, 'reject']);
        Route::post('delete/{id}', [LeaveController::class, 'destroy']);
    });

    Route::prefix('room-rules')->group(function () {
        Route::post('/', [RoomRuleController::class, 'index']);
        Route::post('store', [RoomRuleController::class, 'store']);
        Route::post('update/{id}', [RoomRuleController::class, 'update']);
        Route::post('{id}/accept', [RoomRuleController::class, 'accept']);
        Route::post('{id}/reject', [RoomRuleController::class, 'reject']);
        Route::post('delete/{id}', [RoomRuleController::class, 'destroy']);
    });

    Route::prefix('reports')->group(function () {
        Route::post('/', [ReportController::class, 'index']);
        Route::post('export-pdf', [ReportController::class, 'exportPdf']);
    });
});
