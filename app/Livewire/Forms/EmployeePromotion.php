<?php

namespace App\Livewire\Forms;

use App\DeductionCalculation;
use App\Imports\PromotionImport;
use App\Models\ActivityLog;
use App\Models\Allowance;
use App\Models\Deduction;
use App\Models\SalaryAllowanceTemplate;
use App\Models\SalaryDeductionTemplate;
use App\Models\SalaryStructureTemplate;
use App\Models\SalaryUpdate;
use App\Models\StaffPromotion;
use App\Models\UnionDeduction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class EmployeePromotion extends Component
{
    public $search, $perpage;
    public $record = true, $create, $edit, $ids;
    public $revertPromotionId = null;
    public $payroll_number, $salary_structure, $level, $ledger_fails, $step, $staff_number, $staff_name, $status, $importFilePath, $importFile, $file_name, $arrears_months;
    use LivewireAlert, WithFileUploads, WithPagination, WithoutUrlPagination;
    public $upload_errors;
    protected $listeners = ['delete', 'confirm', 'clearAll'];
    protected $rules = [
        'payroll_number' => 'required',
        'salary_structure' => 'required',
        'level' => 'required',
        'step' => 'required',
        'staff_number' => 'required|',
        'staff_name' => 'required|',
        'arrears_months' => 'nullable|numeric|min:0',
    ];
    //    public function updatedImportFile(){
//        $this->file_name=$this->document->getClientOriginalName();
//    }
    public function create_record()
    {
        $this->clear();
        $this->record = false;
        $this->edit = false;
        $this->create = true;
    }
    public function store()
    {
        $this->validate();
        $promotionObj = new StaffPromotion();
        $promotionObj->payroll_number = $this->payroll_number;
        $promotionObj->salary_structure = $this->salary_structure;
        $promotionObj->level = $this->level;
        $promotionObj->step = $this->step;
        //        $promotionObj->staff_name=$this->staff_name;
//        $promotionObj->staff_number=$this->staff_number;
//        $promotionObj->status=$this->status;
        $promotionObj->arrears_months = $this->arrears_months;
        $promotionObj->type = StaffPromotion::detectType($this->payroll_number, $this->salary_structure);
        $promotionObj->save();
        $this->clear();

        $this->alert('success', 'Staff Promotion/Conversion have been successfully added', ['timer' => 9000]);

    }
    public function clear()
    {
        $this->payroll_number = '';
        $this->salary_structure = '';
        $this->level = '';
        $this->step = '';
        $this->staff_number = '';
        $this->staff_name = '';
        $this->status = '';
        $this->arrears_months = '';
    }
    public function close()
    {
        $this->ledger_fails = [];
        $this->record = true;
        $this->edit = false;
        $this->create = false;
    }
    public function edit_record($id)
    {
        $this->ids = $id;
        $this->record = false;
        $this->edit = true;
        $this->create = false;
        $promotionObj = StaffPromotion::findOrFail($id);
        $user = \App\Models\EmployeeProfile::where('payroll_number', $promotionObj->payroll_number)->first();
        $this->payroll_number = $promotionObj->payroll_number;
        $this->salary_structure = $promotionObj->salary_structure;
        $this->level = $promotionObj->level;
        $this->step = $promotionObj->step;
        $this->status = $promotionObj->status;
        $this->arrears_months = $promotionObj->arrears_months;
        $this->staff_number = $user ? $user->staff_number : '';
        $this->staff_name = $user ? $user->full_name : '';
    }
    public function update($id)
    {
        $this->validate([
            'payroll_number' => 'required',
            'salary_structure' => 'required',
            'level' => 'required',
            'step' => 'required',
            'staff_number' => 'required',
            'staff_name' => 'required',
        ]);
        $promotionObj = StaffPromotion::findOrFail($id);
        $promotionObj->payroll_number = $this->payroll_number;
        $promotionObj->salary_structure = $this->salary_structure;
        $promotionObj->level = $this->level;
        $promotionObj->step = $this->step;
        //        $promotionObj->staff_name=$this->staff_name;
//        $promotionObj->staff_number=$this->staff_number;
        $promotionObj->status = $this->status;
        $promotionObj->arrears_months = $this->arrears_months;
        $promotionObj->type = StaffPromotion::detectType($this->payroll_number, $this->salary_structure);
        $promotionObj->save();
        $this->alert('success', 'Staff Promotion/Conversion have been successfully updated', ['timer' => 9000]);
        $this->close();
    }
    public function deleteId($id)
    {
        $this->ids = $id;
        $this->alert('warning', 'Are you sure you want to delete this record?', [
            'showConfirmButton' => true,
            'onConfirmed' => 'delete',
            'showCancelButton' => true,
            'timer' => 90000,
            'position' => 'center'
        ]);
    }
    public function delete()
    {
        $promotionObj = StaffPromotion::findOrFail($this->ids);
        $promotionObj->delete();
        $this->alert('success', 'Record have been deleted');
    }
    public function updatedPayrollNumber()
    {
        if ($this->payroll_number != '') {
            $user = \App\Models\EmployeeProfile::where('payroll_number', $this->payroll_number)->first();
            if (!is_null($user)) {
                $this->staff_name = $user->full_name;
                $this->staff_number = $user->staff_number;
                $this->level = $user->grade_level;
                $this->step = $user->step;
                $this->salary_structure = $user->salary_structure;
            } else {
                $this->clear();
            }

        }

    }
    public function uploadFile()
    {
        $this->validate([
            'importFile' => 'required|mimes:xlsx',
        ]);
        $this->importFilePath = $this->importFile->store('imports');
        //        Excel::import(new PromotionImport, $this->importFilePath);

        $import = new PromotionImport();
        try {
            $import->import($this->importFilePath);
        } catch (\Throwable $e) {
            // Corrupted / unreadable / wrongly formatted file: tell the user instead of crashing
            \Illuminate\Support\Facades\Log::warning('Promotion upload failed: ' . $e->getMessage());
            \Illuminate\Support\Facades\Storage::delete($this->importFilePath);
            $this->reset('importFile');
            $this->upload_errors = [];
            $this->alert('error', 'The file could not be read. It may be corrupted or not in the sample format. Please download the sample file, fill it in again and re-upload.', ['timer' => 8000]);
            return;
        }
        $this->upload_errors = $import->failures();
        //        dd($import->failures()->collect());
        $failure_array = array();
        foreach ($import->failures() as $failure) {
            $failure->row(); // row that went wrong
            $failure->attribute(); // either heading key (if using heading row concern) or column index
            $failure->errors(); // Actual error messages from Laravel validator
            $failure->values(); // The values of the row that has failed.
            array_push($failure_array, [$failure->values()['payroll_number'], $failure->errors()[0]]);
        }
        $this->reset('importFile');
        $this->upload_errors = $failure_array;
    }
    public function post_to_ledger()
    {
        $this->ledger_fails = [];

        $this->alert('warning', 'Are you sure you want to promote/convert these staffs', [
            'showConfirmButton' => true,
            'onConfirmed' => 'confirm',
            'showCancelButton' => true,
            'timer' => 90000,
            'position' => 'center'
        ]);
    }

    public function confirm()
    {
        $name = "Staff Promotion/Conversion";
        backup_es($name);

        // Only pending records; already posted ones must not be applied again
        $promotions = StaffPromotion::whereNull('status')->get();
        $posted = 0;
        $this->ledger_fails = array();

        foreach ($promotions as $promotion) {
          try {
            $employee = \App\Models\EmployeeProfile::where('payroll_number', $promotion->payroll_number)->first();
            if (is_null($employee)) {
                $this->ledger_fails[] = ['ss' => $promotion->salary_structure, 'l' => $promotion->level, 'id' => null, 'payroll_number' => $promotion->payroll_number, 'reason' => 'Payroll number not found in employee profiles'];
            }
            //           $employeevv=\App\Models\EmployeeProfile::where('payroll_number',"SSE/CA/PF/014")->first();
            if (!is_null($employee)) {



                $salary = SalaryStructureTemplate::where('salary_structure_id', $promotion->salary_structure)->where('grade_level', $promotion->level)->first();
                $a = SalaryAllowanceTemplate::where('salary_structure_id', $promotion->salary_structure)->matchesGradeLevel($promotion->level)->get();
                $d = SalaryDeductionTemplate::where('salary_structure_id', $promotion->salary_structure)->matchesGradeLevel($promotion->level)->get();

                if (!empty($salary) && StaffPromotion::where('payroll_number', $employee->payroll_number)->whereNull('status')->exists()) {
                    $annual_salary = $salary["Step" . $promotion->step];
                    if (empty($annual_salary) || (float) $annual_salary <= 0) {
                        $this->ledger_fails[] = ['ss' => $promotion->salary_structure, 'l' => $promotion->level, 'id' => $employee->id, 'reason' => "Step {$promotion->step} has no salary in the salary template"];
                        continue;
                    }

                    $basic_salary = round($annual_salary / 12, 2);

                    if (SalaryUpdate::where('employee_id', $employee->id)->exists()) {
                        $salary_update = SalaryUpdate::where('employee_id', $employee->id)->first();
                        $old_gross = $salary_update->gross_pay; // Capture OLD gross pay

                        // Store previous grade/step/structure so the posting can be reverted
                        $promotion->old_grade_level = $employee->grade_level;
                        $promotion->old_step = $employee->step;
                        $promotion->old_salary_structure = (string) $employee->salary_structure;
                        $promotion->save();

                        // Conversion = staff moving to a different salary structure (e.g. CONPCASS -> CONUASS).
                        // Decided at posting time so it reflects the employee's structure right now.
                        $is_conversion = (string) $employee->salary_structure !== (string) $promotion->salary_structure;
                        $templatedDeductionIds = [];
                        if ($is_conversion) {
                            // Conversion: wipe every former allowance; the new template re-assigns what applies
                            $salaryUpdateColumns = \Illuminate\Support\Facades\Schema::getColumnListing('salary_updates');
                            foreach (Allowance::pluck('id') as $allowanceId) {
                                if (in_array("A$allowanceId", $salaryUpdateColumns)) {
                                    $salary_update["A$allowanceId"] = 0;
                                }
                            }
                            // Deductions defined in any structure's template are structure-specific.
                            // Those not in the new template are cleared; deductions in no template are kept.
                            $templatedDeductionIds = SalaryDeductionTemplate::distinct()->pluck('deduction_id')->all();
                        }

                        $total_allow = 0;
                        foreach ($a as $key => $allow) {
                            if ($allow->allowance_type == 1) {
                                // Percentage-based: recalculate against new basic salary
                                $amount = round($basic_salary / 100 * $allow->value, 2);
                                $salary_update["A$allow->allowance_id"] = $amount;
                            } elseif ($is_conversion) {
                                // Conversion: fixed allowances come from the new structure's template
                                $amount = $allow->value;
                                $salary_update["A$allow->allowance_id"] = $amount;
                            } else {
                                // Fixed allowance (e.g. Responsibility Allowance): DO NOT change it
                                $amount = $salary_update["A$allow->allowance_id"] ?? $allow->value;
                            }
                            $total_allow += round($amount, 2);
                        }
                        //deduction
                        $total_deduct = 0;
                        foreach (Deduction::where('status', 1)->get() as $deduction) {
                            if ($deduction->id == 1) {
                                // PAYE is always recalculated
                                $paye = app(DeductionCalculation::class);
                                $amount = $paye->compute_tax($basic_salary);
                                $salary_update["D$deduction->id"] = $amount;
                            } else {
                                $dedTemp = SalaryDeductionTemplate::where('salary_structure_id', $promotion->salary_structure)
                                    ->matchesGradeLevel($promotion->level)
                                    ->where('deduction_id', $deduction->id)->first();

                                if (!is_null($dedTemp)) {
                                    if ($dedTemp->deduction_type == 1 || $is_conversion) {
                                        // Percentage-based: recalculate. Conversion: fixed values come from the new template
                                        $amount = $dedTemp->deduction_type == 1
                                            ? round($basic_salary / 100 * $dedTemp->value, 2)
                                            : $dedTemp->value;
                                        // Check pension
                                        if ($dedTemp->deduction_id == 2 || $dedTemp->deduction_id == 3) {
                                            if ($employee->pfa_name == 10) {
                                                $amount = 0.00;
                                            }
                                        }
                                        // Check union
                                        elseif (UnionDeduction::where('deduction_id', $dedTemp->deduction_id)->exists()) {
                                            if (!UnionDeduction::where('deduction_id', $dedTemp->deduction_id)->where('union_id', $employee->staff_union)->exists()) {
                                                $amount = 0.00;
                                            }
                                        }
                                        $salary_update["D$deduction->id"] = $amount;
                                    } else {
                                        // Fixed deduction in template: preserve existing employee value, don't overwrite
                                        $amount = $salary_update["D$deduction->id"] ?? 0;
                                    }
                                } elseif ($is_conversion && in_array($deduction->id, $templatedDeductionIds)) {
                                    // Belonged to another structure's template, not the new one
                                    $salary_update["D$deduction->id"] = 0;
                                } else {
                                    // Deduction not in any template: preserve existing employee value
                                    $amount = $salary_update["D$deduction->id"] ?? 0;
                                }
                            }
                            $total_deduct += round($salary_update["D$deduction->id"] ?? 0, 2);
                        }
                        $salary_update->save();

                        $employee->grade_level = $promotion->level;
                        $employee->step = $promotion->step;
                        $employee->salary_structure = $promotion->salary_structure;
                        $employee->save();
                        // Recalculate totals from ALL allowances/deductions in the record
                        // (not just template ones — fixed allowances like Responsibility must be included)
                        $total_allow = 0;
                        foreach (\App\Models\Allowance::all() as $allowance) {
                            $total_allow += round($salary_update['A' . $allowance->id] ?? 0, 2);
                        }
                        $total_deduct = 0;
                        foreach (Deduction::where('status', 1)->get() as $deduction) {
                            $total_deduct += round($salary_update['D' . $deduction->id] ?? 0, 2);
                        }
                        $total_earning = round($basic_salary + $total_allow, 2);
                        $gross_pay = $total_earning;
                        $net_pay = round($gross_pay - $total_deduct, 2);
                        $salary_update->basic_salary = $basic_salary;
                        $salary_update->total_allowance = $total_allow;
                        $salary_update->total_deduction = $total_deduct;
                        $salary_update->gross_pay = $gross_pay;
                        $salary_update->net_pay = $net_pay;

                        // Calculate Arrears
                        if ($promotion->arrears_months > 0) {
                            $increment = $gross_pay - $old_gross;
                            if ($increment > 0) {
                                $arrears_amount = round($increment * $promotion->arrears_months, 2);
                                // Add to existing arrears
                                $salary_update->salary_arears = ($salary_update->salary_arears ?? 0) + $arrears_amount;
                            }
                        }

                        $salary_update->save();
                        $promotion->type = $is_conversion ? 'conversion' : 'promotion';
                        $promotion->status = 1;
                        $promotion->save();
                        $posted++;
                    } else {
                        $this->ledger_fails[] = ['ss' => $promotion->salary_structure, 'l' => $promotion->level, 'id' => $employee->id, 'reason' => 'Staff has no salary record (salary update) in the ledger'];
                    }
                } else {
                    if ($promotion->status == null) {
                        $data = [
                            'ss' => $promotion->salary_structure,
                            'l' => $promotion->level,
                            'id' => $employee->id,
                            'reason' => 'Grade level is not defined in the salary template',
                        ];
                        array_push($this->ledger_fails, $data);
                    }


                }

            }
          } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Promotion posting failed for ' . $promotion->payroll_number . ': ' . $e->getMessage());
            $this->ledger_fails[] = ['ss' => $promotion->salary_structure, 'l' => $promotion->level, 'id' => $employee->id ?? null, 'payroll_number' => $promotion->payroll_number, 'reason' => 'Error: ' . $e->getMessage()];
          }
        }
        if ($posted > 0) {
            $this->alert('success', "$posted record(s) successfully posted to ledger");
        }
        if (!empty($this->ledger_fails)) {
            $this->alert('warning', count($this->ledger_fails) . ' record(s) could not be posted and are still pending. See the list below for the reasons.', ['timer' => 9000]);
        }
        $user = Auth::user();
        $log = new ActivityLog();
        $log->user_id = $user->id;
        $log->action = "Promoted/converted " . $posted . " staffs";
        $log->save();
    }

    /**
     * When a staff moves to a new salary structure, allowances that came from the old structure's
     * template (and are not in the new one) no longer apply, so zero them. Individually assigned
     * allowances are not in any template and are kept. Deductions are left alone: statutory ones
     * (NHF, pension) still apply and are recalculated if the new structure's template defines them.
     */
    private function clearOldStructureAllowances(SalaryUpdate $salary_update, $employee, $newAllowances): void
    {
        $newAllowanceIds = $newAllowances->pluck('allowance_id')->all();

        $oldAllowances = SalaryAllowanceTemplate::where('salary_structure_id', $employee->salary_structure)
            ->matchesGradeLevel($employee->grade_level)->get();
        foreach ($oldAllowances as $allow) {
            if (!in_array($allow->allowance_id, $newAllowanceIds)) {
                $salary_update["A$allow->allowance_id"] = 0;
            }
        }
    }

    /**
     * Revert a posted promotion/conversion: restore the staff's previous grade, step, salary structure and salary.
     */
    public function confirmRevertPromotion(int $id): void
    {
        $this->revertPromotionId = $id;
        $this->alert('question', 'Revert this promotion/conversion? Employee will be restored to previous grade, step, salary structure and salary.', [
            'showConfirmButton' => true,
            'showCancelButton' => true,
            'onConfirmed' => 'revertPromotion',
            'timer' => 90000,
            'position' => 'center',
            'confirmButtonText' => 'Yes, revert',
        ]);
    }

    public function revertPromotion(): void
    {
        $id = $this->revertPromotionId;
        $this->revertPromotionId = null;
        if (!$id) {
            return;
        }
        $promotion = StaffPromotion::where('id', $id)->where('status', 1)->first();
        if (!$promotion || $promotion->old_grade_level === null || $promotion->old_step === null) {
            $this->alert('warning', 'Record not found or cannot be reverted (no previous grade/step stored).', ['timer' => 5000]);
            return;
        }
        $employee = \App\Models\EmployeeProfile::where('payroll_number', $promotion->payroll_number)->first();
        $salary_update = $employee ? SalaryUpdate::where('employee_id', $employee->id)->first() : null;
        if (!$employee || !$salary_update) {
            $this->alert('warning', 'Employee or salary record not found.', ['timer' => 5000]);
            return;
        }
        $old_ss = $promotion->old_salary_structure;
        $old_level = $promotion->old_grade_level;
        $old_step = $promotion->old_step;
        $salary = SalaryStructureTemplate::where('salary_structure_id', $old_ss)->where('grade_level', $old_level)->first();
        if (!$salary) {
            $this->alert('warning', 'Salary template not found for previous grade/step.', ['timer' => 5000]);
            return;
        }
        $basic_salary = round(($salary['Step' . $old_step] ?? 0) / 12, 2);
        $a = SalaryAllowanceTemplate::where('salary_structure_id', $old_ss)->matchesGradeLevel($old_level)->get();

        $is_conversion_revert = (string) $old_ss !== (string) $employee->salary_structure;
        $templatedDeductionIds = [];
        if ($is_conversion_revert) {
            // Reverting a conversion: wipe allowances of the structure being left, the old template re-assigns its own
            $salaryUpdateColumns = \Illuminate\Support\Facades\Schema::getColumnListing('salary_updates');
            foreach (Allowance::pluck('id') as $allowanceId) {
                if (in_array("A$allowanceId", $salaryUpdateColumns)) {
                    $salary_update["A$allowanceId"] = 0;
                }
            }
            $templatedDeductionIds = SalaryDeductionTemplate::distinct()->pluck('deduction_id')->all();
        }
        $total_allow = 0;
        foreach ($a as $allow) {
            $amount = $allow->allowance_type == 1
                ? round($basic_salary / 100 * $allow->value, 2)
                : $allow->value;
            $salary_update['A' . $allow->allowance_id] = $amount;
        }
        $salaryUpdateColumns = $salaryUpdateColumns ?? \Illuminate\Support\Facades\Schema::getColumnListing('salary_updates');
        foreach (Allowance::pluck('id') as $allowanceId) {
            if (in_array("A$allowanceId", $salaryUpdateColumns)) {
                $total_allow += round($salary_update["A$allowanceId"] ?? 0, 2);
            }
        }

        $total_deduct = 0;
        foreach (Deduction::where('status', 1)->get() as $deduction) {
            if ($deduction->id == 1) {
                $amount = app(DeductionCalculation::class)->compute_tax($basic_salary);
            } else {
                $dedTemp = SalaryDeductionTemplate::where('salary_structure_id', $old_ss)
                    ->matchesGradeLevel($old_level)
                    ->where('deduction_id', $deduction->id)->first();
                if (!is_null($dedTemp)) {
                    $amount = $dedTemp->deduction_type == 1
                        ? round($basic_salary / 100 * $dedTemp->value, 2)
                        : $dedTemp->value;
                    if ($dedTemp->deduction_id == 2 || $dedTemp->deduction_id == 3) {
                        if ($employee->pfa_name == 10) {
                            $amount = 0.00;
                        }
                    } elseif (UnionDeduction::where('deduction_id', $dedTemp->deduction_id)->exists()) {
                        if (!UnionDeduction::where('deduction_id', $dedTemp->deduction_id)->where('union_id', $employee->staff_union)->exists()) {
                            $amount = 0.00;
                        }
                    }
                } elseif ($is_conversion_revert && in_array($deduction->id, $templatedDeductionIds)) {
                    $amount = 0;
                } else {
                    $amount = $salary_update['D' . $deduction->id] ?? 0;
                }
            }
            $salary_update['D' . $deduction->id] = $amount;
            $total_deduct += round($amount, 2);
        }

        $employee->grade_level = $old_level;
        $employee->step = $old_step;
        $employee->salary_structure = $old_ss;
        $employee->save();
        $salary_update->basic_salary = $basic_salary;
        $salary_update->total_allowance = $total_allow;
        $salary_update->total_deduction = $total_deduct;
        $salary_update->gross_pay = round($basic_salary + $total_allow, 2);
        $salary_update->net_pay = round($salary_update->gross_pay - $total_deduct, 2);
        $salary_update->save();
        $promotion->status = 2; // Reverted
        $promotion->save();
        $this->alert('success', 'Reverted successfully.');
    }

    public function clear_record()
    {
        $this->alert('warning', 'Are you sure you want to clear all records', [
            'showConfirmButton' => true,
            'onConfirmed' => 'clearAll',
            'showCancelButton' => true,
            'timer' => 90000,
            'position' => 'center'
        ]);
    }
    public function clearAll()
    {
        try {
            // delete() instead of truncate(): truncate fails/commits implicitly on MySQL and can be blocked by privileges
            $count = StaffPromotion::query()->delete();
            $this->resetPage();
            $this->alert('success', "$count record(s) cleared successfully");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Promotion clear failed: ' . $e->getMessage());
            $this->alert('error', 'Could not clear records: ' . $e->getMessage(), ['timer' => 9000]);
        }
    }


    public function render()
    {
        $promotions = StaffPromotion::paginate(50);

        return view('livewire.forms.employee-promotion', compact('promotions'))->extends('components.layouts.app');
    }
}
