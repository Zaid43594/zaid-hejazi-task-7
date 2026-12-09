# DESIGN

Design notes for the Dental Clinic API (Task 07).

## 1. What I discovered while coding that was not in the analysis

1. **The end time must be stored on the appointment, not derived from the doctor.**
   If the manager changes a doctor's `slot_duration`, recomputing `end_time` from the doctor would silently change
   old appointments and break overlap checks. `start_time` and `end_time` are written when the booking is created
   and the client never sends `end_time`.

2. **A doctor can have several shifts on the same day** (for example 09:00-12:00 and 16:00-20:00).
   A single `start/end` per weekday was not enough, so `doctor_schedules` has one row per shift, shifts of the same
   day must not overlap, and each shift is split into slots separately (a slot must fit completely inside a shift).

3. **Changing a schedule when appointments already exist.**
   Deleting or auto-cancelling the patients' appointments would be harmful. The schedule endpoints save the change,
   and return `affected_appointment_ids` (future pending/confirmed appointments that are no longer inside an active
   shift) with a warning message, so reception can reschedule them.

## 2. Two design decisions and why

### Decision A - the medical record is a separate entity (`medical_records`), one-to-one with the appointment

Alternative: add `diagnosis`, `prescription`... columns to `appointments`.
Reasons for a separate table:
- **Different audience.** Reception must see appointments but must never read a diagnosis. With a separate model the
  sensitive data is never loaded by the appointment listing queries and never appears in `AppointmentResource`.
- **Different lifecycle.** An appointment exists from booking time, a record only exists after the patient arrived
  (written while the status is `arrived` or `completed`). `unique(appointment_id)` guarantees one record per visit.
- **Different permissions.** Reading uses `medicalRecord.viewAll|viewOwn`, writing uses `medicalRecord.write`
  plus the ownership policy, so each can be changed in the roles API without touching appointment permissions.

### Decision B - permissions (not role names) protect every route, with policies for ownership

Routes use `permission:xxx` middleware, never `role:xxx`. Roles are only bundles of permissions managed at runtime
by the manager (create "accountant", add/revoke permissions, assign to users) with no code change or deployment.
Permissions answer "can this kind of user do this action?", and policies answer "may this user do it on this
specific record?" (doctor owns the appointment, patient owns the booking). A permission alone is never enough for
owner-restricted actions such as writing a medical record.

## 3. Where the booking and slot rules live, and why

| Rule | Location |
|------|----------|
| Slot grid generation (doctor shifts split by `slot_duration`) | `app/Services/SlotService.php` (`gridStarts`, `availableSlots`) |
| Booking rules: past date, 60-day horizon (self-booking), restricted patient, doctor/specialty match, working hours, overlap checks, concurrency | `app/Services/BookingService.php` (`book`) |
| 6-hour cancellation rule | `app/Services/BookingService.php` (`cancel`) |
| Status transitions and no-show restriction (2 no-shows in 60 days = 2 weeks) | `app/Services/AppointmentStatusService.php` |
| Slot uniqueness as the last line of defence | Database unique index `uniq_doctor_active_slot` |
| Input shape (types, formats) | Controller `validate()` |
| Who may call an endpoint / touch a record | Route `permission:` middleware + `AppointmentPolicy` |
| Error format and status codes | `BusinessRuleException` + handlers in `bootstrap/app.php` |

**Why services instead of controllers or models:**
- The same rules apply no matter who books (patient or reception), so they must exist once. The service receives the
  acting user and decides by permission (`appointment.bookForPatient`, `appointment.cancelAny`), not by role name.
- The slot listing and the booking validation use the same `gridStarts()` method, so a time shown as available is
  exactly a time that can be booked.
- Controllers stay thin (validate, authorize, call the service, format the response), and the rules are easy to test
  and to explain.
- Rules that need atomicity (lock, check, insert) must run in one `DB::transaction`. This is natural in a service
  and awkward to scatter across controllers or model events.

Concurrency flow: validate input -> compute the end time on the server -> open a transaction -> lock the doctor row,
then the patient row (always in this order to avoid deadlocks) -> check doctor and patient overlap among active
appointments -> insert. If two requests race, the second waits for the lock, finds the slot taken and receives
`409 Conflict`; if anything slips through, the unique index rejects it and the same 409 is returned.