# Payroll – SQL to run on live

Database changes made on local for **payroll** (database `hrmplus`). Run them on live in number order.
Every file picks rows by condition (no fixed ids) and is safe to run twice.

| # | File | What it does | Code change that goes with it | Run on live |
|---|------|--------------|-------------------------------|-------------|
| 001 | `001_fix_increment_component_percent.sql` | Repairs Basic / HRA **%** in `hrm_EmployeeEarningComponents` that the old increment save overwrote with rupee amounts (local: employee 9519, Basic 11000% → 100%). Backup table: `hrm_EmployeeEarningComponents_bak_001`. | `payroll/modal/hrm_modal.php` → `SaveEmployeeSalaryIncrement` (step 4 no longer writes amounts into % rows; new salary row also gets `NetSalary`) | ☑ live 2026-11-23 (1 row: 9519 Basic 11000% → 100%) · local 2026-11-23 |
| 002 | `002_day_status_change.sql` | New table `hrm_EmployeeDayStatusChange`: admin changes the **status of any day** (Present / Half Day / Absent / Leave / Week Off / Holiday, column `NewStatus`) for one employee from the Daily Breakdown popup. Undo / a newer change / a time edit keeps the row (fills `tedit`). No data changed. (2026-12-06: first only "→ Absent", then any status — same table, no new SQL.) | `payroll/functions/hrm_FunctionMaster.php` → `buildEmployeeMonthAttendance` reads the table, `ensureDayStatusChangeTable`; `payroll/modal/hrm_salarymodal.php` → `changeDayStatus`; `payroll/assets/js/hrm.js` popup buttons | ☐ live · local 2026-12-06 |
| 003 | `003_salary_hold.sql` | New table `hrm_EmployeeSalaryHold`: admin puts an employee's salary of a month **on hold** (Salary Calculation); Salary Approval → Create Book skips it until released. Release keeps the row (fills `tedit`). No data changed. | `payroll/functions/hrm_FunctionMaster.php` → `ensureSalaryHoldTable`, `getSalaryHoldMap`, `salaryHoldCellHtml`; `payroll/modal/hrm_salarymodal.php` → `holdSalary`, `EmplistforCalculateSalaryhtml`, `PendingBookFromCalculatedSalaryData`, `CreateBookFromCalculatedSalaryData`; `payroll/approveSalary.php`, `payroll/salary_monthlyview.php`, `payroll/assets/js/hrm.js` | ☐ live · local 2026-12-06 |

**How to run a data-fix file:** the file selects `hrmplus` itself. In MySQL Workbench click in the editor without selecting any text and press **Ctrl+Shift+Enter** (Execute all). Run it once as-is (it previews and rolls back), check the BEFORE / AFTER output, then change the last `ROLLBACK;` to `COMMIT;` and run again.
Deploy the code change at the same time, otherwise the next increment breaks the % again.
