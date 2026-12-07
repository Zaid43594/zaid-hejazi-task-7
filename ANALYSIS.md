## 1. Who is the client, and what is his problem with dismantling the old system?
Client: Manager of a dental clinic complex, looking to build a reliable and well-structured RESTful API.
- Hiding buttons on mobile devices only: Implement authentication via JWT.
- Booking two appointments with the same doctor at the same time: Enclose the booking process within a database transaction, utilizing record locking and database constraints to prevent conflicts.
- Inconsistent responses: Implement a standardized response system.

## 2. A table outlining the full roles and permissions (manager, receptionist, doctor, patient)?
|Operation | Manager | Receptionist | Doctor | Patient |
|--------- | ------- | ------------ | ------ | ------- |
|Login,Logout,View Profile | Allowed | Allowed | Allowed | Allowed |
|Managing roles, permissions, and their assignment to staff | Allowed | Not Allowed | Not Allowed | Not Allowed |
|Managing specialties and physicians, and linking specialties | Allowed | Not Allowed | Not Allowed | Not Allowed |
|Defining weekly work schedules and consultation durations for physicians | Allowed | Not Allowed | Not Allowed | Not Allowed |
|Viewing specialties, physicians, and available time slots | Allowed | Allowed | Allowed | Allowed |
|Booking an appointment | Allowed | Allowed (for existing or new patients) | Not Allowed | Allowed (subject to conditions: account not restricted, time slot available, no scheduling conflicts, not in the past, and within working hours) |
|Viewing appointments | Allowed | Allowed | Allowed (restricted to their own appointments) | Allowed (restricted to their own past and upcoming appointments) |
|Canceling an appointment | Allowed | Allowed | Not Allowed | Allowed (restricted to their own appointment, provided it is canceled at least 6 hours in advance) |
|Recording patient arrival or absence | Allowed | Allowed | Not Allowed | Not Allowed |
|Removing restrictions from a patient account | Allowed | Not Allowed | Not Allowed | Not Allowed |
|Accessing medical records (diagnoses, prescriptions, and procedures) | Allowed | Not Allowed | Allowed (restricted to their own appointments) | Allowed (restricted to their own completed appointments) |
|Adding or modifying medical records | Not Allowed | Not Allowed | Allowed (restricted to the physician assigned to the appointment) | Not Allowed |

## 3. Entities, relationships, and data structure?
1. Is the medical record part of the appointment schedule, or is it a separate entity? And why?
The medical record is a separate entity (`medical_records`) from the appointment schedule (`appointments`), linked by a one-to-one relationship.
Reasons:
- Reception staff need to access the appointment schedule to manage bookings, check-ins, and no-shows; however, they must be strictly prohibited from viewing or modifying medical diagnoses.
- Most appointments (such as those that are pending, confirmed, cancelled, or marked as a no-show) do not have an associated diagnosis or prescription. Including these fields within the appointment schedule would result in most rows containing unnecessary NULL values.

2. How is a doctor’s weekly schedule stored?
A doctor’s weekly schedule is stored in a separate table (`doctor_schedules`) as recurring availability rules based on the days of the week (e.g., Sundays and Tuesdays from 10:00 to 16:00). Meanwhile, the fixed duration for each consultation—stored as `slot_duration` (in minutes, such as 30 or 45)—is kept within the doctor’s profile (`doctor_profiles`). Mechanism and generation process: Storing the weekly schedule: Each record in `doctor_schedules` specifies the doctor, the day of the week (0 for Sunday through 6 for Saturday), the start time (`start_time`), the end time (`end_time`), and an active status (`is_active`). Multiple records can be added for the same day if a doctor’s shift is split into two periods (e.g., morning and evening). Dynamically generating available slots: When a request is made for a doctor’s availability on a specific date, the system identifies the day of the week for that date, retrieves the doctor’s active shifts for that day, divides them into time slots based on the `slot_duration`, and then excludes any appointments already booked for that date. Consequently, if an appointment is canceled, that time slot immediately becomes available again, eliminating the need for manual updates to the schedule.

- Users, doctor_profiles (1:1)
Each user acting as a doctor has a single login account and one doctor profile containing their consultation duration and professional details. This prevents the general 'users' table from becoming cluttered with doctor-specific fields.
- Users, patient_profiles (1:1)
Each patient has a single login account and one patient profile, which includes their restriction status (e.g., account suspension/limitation), the expiration date of such restrictions, and basic personal information. This allows for clear linking of appointments and attendance/absence records.
- doctor_profiles, specialties (M:N via doctor_specialty)
A doctor may have one or more specialties, and a single specialty can be associated with multiple doctors within the medical complex.
- doctor_schedules, doctor_profiles (1:N)
A doctor may work on several days of the week (or have multiple shifts per day); each record represents a specific work shift for that doctor.
- patient_profiles, appointments (1:N)
A single patient can book multiple appointments (past or future) over time, with each appointment belonging to one specific patient.
- doctor_profiles, appointments (1:N)
A doctor handles multiple appointments within their schedule; each appointment is assigned to a single doctor to prevent scheduling conflicts and to keep each doctor’s schedule distinct.
- specialties, appointments (1:N)
A single specialty encompasses multiple appointments. Specifying a `specialty_id` for an appointment clarifies which specialty the booking is for—particularly useful if a doctor practices in multiple specialties.
- appointments, medical_records (1:1)
Each visit or appointment results in a single, independent medical record containing diagnoses, prescriptions, and procedures. Keeping this separate ensures the privacy of medical data and prevents non-clinical staff (such as receptionists) from accessing it.

__Tables__

1) users
Stores basic user accounts (administrator, receptionist, doctor, patient), login credentials, and account status.
- id: The user's unique identifier
- name: The user's full name
- phone: A unique phone number used for login and communication
- email: Email address (optional)
- password: The encrypted password
- is_active: The account's activation status
- created_at and updated_at: The date of creation and the date of the last update

2) doctor_profiles
This represents the professional profile for a doctor's account and defines the fixed duration for their medical consultations.
- id: The primary identifier for the doctor's profile.
- user_id: Links the account to the users table (a 1:1 relationship).
- bio: A brief professional biography of the doctor.
-slot_duration: The duration of a consultation in minutes (e.g., 30 or 45 minutes).
- created_at and updated_at: The timestamps for when the profile was created and last updated.

3) specialties
Includes the medical specialties available at the clinic complex.
- id: The primary identifier for the specialty
- name: The name of the specialty
- description: A description of the specialty
- is_active: The activation status of the specialty
- created_at and updated_at: The date of creation and the date of the last update

4) doctor_specialty
An intermediary table linking doctors to specialties (a many-to-many [M:N] relationship), as a doctor may have one or more specialties.
- doctor_profile_id: Doctor profile identifier
- specialty_id: Specialty identifier

5) doctor_schedules
Stores the recurring weekly shift rules for each doctor, based on the day of the week and working hours.
- id: The primary identifier for the shift period
- doctor_profile_id: The identifier for the doctor's profile
- day_of_week: The day of the week (0 for Sunday through 6 for Saturday)
- start_time: The start time of the shift
- end_time: The end time of the shift
- is_active: The activation status of the shift period
- created_at and updated_at: The date of creation and the date of the last update

6) patient_profiles
Represents a patient’s profile, their basic information, and any self-booking restrictions resulting from absences.
- id: The primary identifier for the patient profile.
- user_id: Links the account to the users table (1:1 relationship).
- date_of_birth: Date of birth.
- gender: Gender.
- notes: General remarks.
- is_restricted: Indicates whether the patient’s account is restricted from self-booking.
- restricted_until: The expiration date for a temporary restriction.
- created_at and updated_at: The date of creation and the date of the last update.

7) appointments
Stores all appointments, their status, and the party that booked or cancelled them.
- id: The unique identifier for the appointment
- patient_profile_id: The identifier for the patient's profile
- doctor_profile_id: The identifier for the doctor's profile
- specialty_id: The identifier for the specialty for which the appointment was booked
- appointment_date: The date of the appointment
- start_time: The start time of the appointment
- end_time: The end time of the appointment
- status: The status of the appointment (pending, confirmed, arrived, completed, cancelled, no_show)
- booked_by: The identifier of the user who created the booking
- cancelled_by: The identifier of the user who cancelled the appointment (if applicable)
- cancellation_reason: The reason for cancellation (if applicable)
- created_at and updated_at: The date of creation and the date of the last update

8) medical_records
Each medical record is stored independently for every appointment (a 1:1 relationship) to ensure privacy and prevent reception staff from accessing or modifying it.
- id: The primary identifier for the medical record
- appointment_id: The associated appointment identifier (unique 1:1 relationship)
- diagnosis: The medical diagnosis
- prescription: The medical prescription
- procedures: The procedures performed
- notes: The physician’s notes
- created_at and updated_at: The date of creation and the date of the last update

![](ERD.png)

## 4. What are the "unbreakable" rules? When are they checked, and what are the response code and message returned when one is broken?
- Prevention of past-date bookings: Checked at the time of a booking request; if violated, a message is returned (422) stating that booking for a past date or time is not permitted.
- Adherence to the physician’s schedule and consultation duration: Checked at the time of a booking request; if violated, a message is returned (422) indicating that the requested time falls outside the physician’s working hours or does not align with the consultation duration.
- Specialty-physician alignment: Checked at the time of a booking request; if violated, a message is returned (422) stating that the selected physician is not associated with the chosen specialty.
- Prevention of overlapping appointments for the same physician: Checked within a database transaction using a synchronization lock; if violated, a message is returned (409) stating that the requested time has just been booked.
- Prevention of conflicting appointments for the same patient: Checked within a database transaction using a synchronization lock; if violated, a message is returned (409) indicating that the patient already has another appointment at that time.
- 6-hour cancellation policy for patients: Checked when a patient attempts to cancel an appointment; if violated, a message is returned (422) requiring cancellations to be made at least 6 hours in advance, or instructing the patient to contact the reception desk.
- Automatic restriction following two "no-show" instances within 60 days: Checked when a "no-show" status is recorded; if the condition is met, the patient’s account is automatically restricted for two weeks.
- Prevention of self-booking for restricted patients: Checked when a patient attempts to book an appointment independently; if violated, a message is returned (403) explaining that the account is temporarily restricted and that bookings must be made through the reception or administration.
- Isolation of the physician’s schedule from others -	Physicians: Checked when viewing a physician’s appointment schedule; if a violation occurs, a "403 Forbidden" response is returned, preventing access to another physician’s appointments.
- Medical Record Exclusivity (Physician-Specific): Verified via permissions and policies; if a violation occurs, a "403 Forbidden" response is returned, indicating a lack of authorization to access or modify the record.
- Protection of Roles and the Primary Administrative Account: Verified when an attempt is made to modify or delete sensitive roles or accounts; if a violation occurs, a "403 Forbidden" response is returned, prohibiting the modification or deletion of the primary account.

## 5. Appointment Statuses and Workflow (Pending, Confirmed, Arrived, Completed, Cancelled, No-show): Define the permitted transitions between these statuses and specify who is authorized to perform each transition.
Appointment statuses are: pending, confirmed, arrived, completed, cancelled, and no_show.
- From "Initial" to "Pending": Permitted for patients booking an appointment for themselves, subject to applicable terms.
- From "Initial" to "Confirmed": Permitted for receptionists or managers when booking on behalf of a patient (this bypasses restrictions that might otherwise apply to patient-initiated bookings).
- From "Pending" to "Confirmed": Permitted for receptionists or managers to confirm an appointment.
- From "Pending" or "Confirmed" to "Cancelled": Permitted for patients (provided there are at least 6 hours remaining before the appointment time) and for receptionists or managers (at any time); the time slot becomes available again immediately.
- From "Pending" or "Confirmed" to "Arrived": Permitted for receptionists or managers upon the patient’s arrival at the clinic.
- From "Pending" or "Confirmed" to "No-Show": Permitted for receptionists or managers if the patient fails to appear; this is recorded in the patient’s "no-show" count for the preceding 60-day period.
- From "Arrived" to "Completed": Permitted only for the physician assigned to the appointment, once the examination is concluded and the medical record has been documented.
- Final Statuses ("Completed", "Cancelled", "No-Show"): These statuses cannot be transitioned to any other state within the standard workflow.

## 6. Questions directed to the customer?
1. If the manager changes a doctor’s shift for a specific day and there are previously booked appointments outside the new shift, how are they dealt with?
Programmatic assumption: Preserving appointments booked in advance without being automatically deleted so that patients are not harmed without their knowledge, returning a clear alert to the manager/reception of the presence of affected appointments to reschedule them, and applying the new working hours to available times in the future.

2. Can a doctor have two working shifts on the same day (for example, a morning shift and an evening shift with a break in between)?
Programming Assumption: Supports storing more than one record in a doctor's timesheet for the same day as long as the time periods do not intersect, so that the available times for each period are generated separately.

3. If Sunday is on the doctor’s weekly schedule, but the doctor is on emergency leave, how is this exception managed without deleting his permanent weekly schedule?
Programming assumption: keep the recurring weekly schedule as is, with the possibility of adding exceptions/holidays with a specific date or closing a specific day when needed, so that this day is excluded from generating available times.

4. If the manager decides to change the fixed consultation time for a particular doctor (for example, from 30 minutes to 45 minutes), does this change apply to previously booked appointments or only to future unbooked times?
Programming assumption: start_time and end_time are stored explicitly within each appointment record when it is created, so that existing appointments are not affected by the doctor's slot_duration modification, and the modification is applied exclusively when calculating and generating new available time slots.

5. Is the patient allowed to book an appointment after a full year, for example, from today’s date, or is there a time limit for advance booking (such as the next 30 or 60 days) to avoid freezing the doctors’ schedule for long periods?
Programming assumption: Defining a default, adjustable time horizon (e.g. 60 days maximum for self-booking from the application) while allowing management and reception to book for any future date when needed.