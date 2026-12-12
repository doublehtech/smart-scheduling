<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

class CreateNhanVienRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $hoTen = trim((string)($this->input('ho_ten') ?? $this->input('name') ?? ''));
        $soDienThoai = trim((string)($this->input('so_dien_thoai') ?? $this->input('phone') ?? ''));
        $rawEmail = $this->input('email') ?? $this->input('account.email');
        $email = (!empty($rawEmail) && trim((string)$rawEmail) !== '') ? trim((string)$rawEmail) : null;

        $merges = [
            'ho_ten'        => $hoTen !== '' ? $hoTen : null,
            'so_dien_thoai' => $soDienThoai !== '' ? $soDienThoai : null,
        ];

        if ($this->has('birthDate') || $this->has('ngay_sinh')) {
            $rawBirth = $this->input('ngay_sinh') ?? $this->input('birthDate');
            $merges['ngay_sinh'] = (!empty($rawBirth) && trim((string)$rawBirth) !== '') ? trim((string)$rawBirth) : null;
        }

        if ($this->has('contract') || $this->has('loai_hop_dong')) {
            $merges['loai_hop_dong'] = $this->input('loai_hop_dong') ?? $this->input('contract');
        }

        if ($this->has('hourlyWage') || $this->has('muc_luong_gio')) {
            $merges['muc_luong_gio'] = $this->input('muc_luong_gio') ?? $this->input('hourlyWage');
        }

        if ($this->has('status') || $this->has('trang_thai')) {
            $merges['trang_thai'] = $this->input('trang_thai') ?? $this->input('status');
        }

        if ($this->has('role') || $this->has('roles') || $this->has('role_tag_id')) {
            $roleVal = $this->input('role');
            if (empty($roleVal) && is_array($this->input('roles')) && count($this->input('roles')) > 0) {
                $roleVal = $this->input('roles')[0];
            }
            if (!empty($roleVal)) {
                $merges['role'] = $roleVal;
            }
        }

        if ($email !== null) {
            $merges['email'] = $email;
        }

        $this->merge($merges);
    }

    public function rules(): array
    {
        return [
            'ho_ten'        => ['required','string','min:2', 'max:50', "regex:/^[\p{L}\s'\-]+$/u"],
            'so_dien_thoai' => ['required','string','max:20', 'regex:/^0\d{9}$/'],
            'ngay_sinh'     => 'nullable|date_format:Y-m-d|before_or_equal:-15 years midnight|after_or_equal:-120 years midnight',
            'loai_hop_dong' => 'nullable|string|max:50',
            'muc_luong_gio' => 'nullable|numeric|gt:0',
            'role_tag_id'   => 'nullable|integer',
            'role'          => 'nullable|string',
            'trang_thai'    => 'nullable|string|max:30',
            'email'         => 'nullable|email|max:255|unique:tai_khoans,email',
            'password'      => 'nullable|string|min:6',
        ];
    }

    public function messages(): array
    {
        return [
            'ho_ten.min' => 'Họ và tên phải từ 2 đến 50 ký tự.',
            'ho_ten.max' => 'Họ và tên phải từ 2 đến 50 ký tự.',
            'ho_ten.regex' => "Họ và tên chỉ được chứa chữ cái, khoảng trắng, dấu ' hoặc -.",
            'so_dien_thoai.regex' => 'Số điện thoại không hợp lệ (10 số Việt Nam, ví dụ: 0912345678).',
            'muc_luong_gio.gt' => 'Mức lương theo giờ phải là số nguyên dương (> 0 VNĐ).',
            'ngay_sinh.date_format'     => 'Ngày sinh không hợp lệ.',
            'ngay_sinh.before_or_equal' => 'Nhân viên phải đủ 15 tuổi trở lên và ngày sinh không được lớn hơn ngày hiện tại.',
            'ngay_sinh.after_or_equal'  => 'Tuổi không được vượt quá 120.',
            'ho_ten.required'        => 'Họ và tên không được để trống.',
            'so_dien_thoai.required' => 'Số điện thoại không được để trống.',
            'muc_luong_gio.numeric'  => 'Mức lương phải là chữ số.',
            'email.email'            => 'Email không đúng định dạng.',
            'email.unique'           => 'Email này đã tồn tại trong hệ thống.',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        $response = response()->json([
            'status'  => false,
            'message' => $validator->errors()->first(),
            'errors'  => $validator->errors(),
        ], 422);

        throw new ValidationException($validator, $response);
    }
}
