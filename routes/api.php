<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DoctorScheduleController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\RBAC\RoleController;
use App\Http\Controllers\Api\SlotController;
use App\Http\Controllers\Api\SpecialtyController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Authenticated
Route::middleware('auth:api')->group(function () {

    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Roles & permissions management
    Route::get('/permissions', [RoleController::class, 'permissions'])
        ->middleware('permission:permissions.viewAll');

    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:role.viewAll');

    Route::post('/roles', [RoleController::class, 'store'])
        ->middleware('permission:role.create');

    Route::get('/roles/{role}', [RoleController::class, 'show'])
        ->middleware('permission:role.view');

    Route::put('/roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:role.update');

    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('permission:role.delete');

    Route::get('/roles/{role}/permissions', [RoleController::class, 'rolePermission'])
        ->middleware('permission:role.viewPermissions');

    Route::post('/roles/{role}/permissions', [RoleController::class, 'addPermission'])
        ->middleware('permission:role.assignPermission');

    Route::delete('/roles/{role}/permissions', [RoleController::class, 'removePermission'])
        ->middleware('permission:role.removePermission');

    Route::post('/roles/{role}/assign-user', [RoleController::class, 'assignRoleToUser'])
        ->middleware('permission:role.assignUser');

    // Available slots
    Route::get('/doctors/{doctor}/slots', [SlotController::class, 'index'])
        ->middleware('permission:slot.view');

    // Appointments
    Route::get('/appointments', [AppointmentController::class, 'index'])
        ->middleware('permission:appointment.viewAll|appointment.viewOwn');

    Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])
        ->middleware('permission:appointment.viewAll|appointment.viewOwn');

    Route::post('/appointments', [AppointmentController::class, 'store'])
        ->middleware('permission:appointment.book|appointment.bookForPatient');

    Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
        ->middleware('permission:appointment.cancel|appointment.cancelAny');

    // Appointment status workflow
    Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])
        ->middleware('permission:appointment.confirm');

    Route::post('/appointments/{appointment}/arrive', [AppointmentController::class, 'arrive'])
        ->middleware('permission:appointment.markArrived');

    Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'noShow'])
        ->middleware('permission:appointment.markNoShow');

    Route::post('/appointments/{appointment}/complete', [AppointmentController::class, 'complete'])
        ->middleware('permission:appointment.complete');

    // Medical records
    Route::get('/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'show'])
        ->middleware('permission:medicalRecord.viewAll|medicalRecord.viewOwn');

    Route::put('/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'upsert'])
        ->middleware('permission:medicalRecord.write');

    // Doctor's own schedule
    Route::get('/doctors/{doctor}/appointments', [AppointmentController::class, 'forDoctor'])
        ->middleware('permission:appointment.viewAll|appointment.viewOwn');


    // Specialties
    Route::get('/specialties', [SpecialtyController::class, 'index'])->middleware('permission:specialty.viewAll');
    Route::get('/specialties/{specialty}', [SpecialtyController::class, 'show'])->middleware('permission:specialty.viewAll');
    Route::post('/specialties', [SpecialtyController::class, 'store'])->middleware('permission:specialty.create');
    Route::put('/specialties/{specialty}', [SpecialtyController::class, 'update'])->middleware('permission:specialty.update');
    Route::delete('/specialties/{specialty}', [SpecialtyController::class, 'destroy'])->middleware('permission:specialty.delete');

    // Doctors
    Route::get('/doctors', [DoctorController::class, 'index'])->middleware('permission:doctor.viewAll');
    Route::get('/doctors/{doctor}', [DoctorController::class, 'show'])->middleware('permission:doctor.viewAll');
    Route::post('/doctors', [DoctorController::class, 'store'])->middleware('permission:doctor.create');
    Route::put('/doctors/{doctor}', [DoctorController::class, 'update'])->middleware('permission:doctor.update');
    Route::delete('/doctors/{doctor}', [DoctorController::class, 'destroy'])->middleware('permission:doctor.delete');
    Route::put('/doctors/{doctor}/specialties', [DoctorController::class, 'assignSpecialties'])->middleware('permission:doctor.assignSpecialty');

    // Doctor schedules
    Route::get('/doctors/{doctor}/schedules', [DoctorScheduleController::class, 'index'])->middleware('permission:schedule.viewAll');
    Route::post('/doctors/{doctor}/schedules', [DoctorScheduleController::class, 'store'])->middleware('permission:schedule.create');
    Route::put('/schedules/{schedule}', [DoctorScheduleController::class, 'update'])->middleware('permission:schedule.update');
    Route::delete('/schedules/{schedule}', [DoctorScheduleController::class, 'destroy'])->middleware('permission:schedule.delete');

    // Patients
    Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:patient.create');
    Route::post('/patients/{patient}/remove-restriction', [PatientController::class, 'removeRestriction'])
        ->middleware('permission:patient.removeRestriction');
});
