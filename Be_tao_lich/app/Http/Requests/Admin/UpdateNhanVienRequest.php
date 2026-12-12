<?php

namespace App\Http\Requests\Admin;

use App\Models\NhanVien;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

class UpdateNhanVienRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawId = $this->route('id') ?? $this->input('nhan_vien_id') ?? $this->input('id');
        $nhanVienId = $rawId ? (int) preg_replace('/[^0-9]/', '', (string)$rawId) : null;
        $nhanVien = $nhanVienId ? NhanVien::find($nhanVienId) : null;

        $merges = [];

        // Đồng bộ id nhân viên
        if ($nhanVienId && !$this->has('nhan_vien_id')) {
            $merges['nhan_vien_id'] = $nhanVienId;
        }

        // Đồng bộ họ tên: nếu gửi name và chưa có ho_ten, dùng name.
        // Nếu cả hai không gửi và nhân viên đã tồn tại, dùng dữ liệu hiện có trong hồ sơ
        if ($this->has('name') && !$this->has('ho_ten')) {
            $merges['ho_ten'] = $this->input('name');
        } elseif (!$this->has('ho_ten') && !$this->has('name') && $nhanVien) {
            $merges['ho_ten'] = $nhanVien->ho_ten;
        }

        // Đồng bộ số điện thoại: tương tự họ tên
        if ($this->has('phone') && !$this->has('so_dien_thoai')) {
            $merges['so_dien_thoai'] = $this->input('phone');
        } elseif (!$this->has('so_dien_thoai') && !$this->has('phone') && $nhanVien) {
            $merges['so_dien_thoai'] = $nhanVien->so_dien_thoai;
        }

        // Đồng bộ ngày sinh
        if ($this->has('birthDate') && !$this->has('ngay_sinh')) {
            $merges['ngay_sinh'] = $this->input('birthDate');
        }

        // Đồng bộ hợp đồng
        if ($this->has('contract') && !$this->has('loai_hop_dong')) {
            $merges['loai_hop_dong'] = $this->input('contract');
        }

        // Đồng bộ lương giờ
        if ($this->has('hourlyWage') && !$this->has('muc_luong_gio')) {
            $merges['muc_luong_gio'] = $this->input('hourlyWage');
        }

        // Đồng bộ trạng thái
        if ($this->has('status') && !$this->has('trang_thai')) {
            $merges['trang_thai'] = $this->input('status');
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

        // Đồng bộ email và mật khẩu từ object account nếu có
        if (!$this->has('email') && $this->input('account.email')) {
            $merges['email'] = $this->input('account.email');
        }
        if (!$this->has('password') && $this->input('account.password')) {
            $merges['password'] = $this->input('account.password');
        }

        if (!empty($merges)) {
            $this->merge($merges);
        }
    }

    public function rules(): array
    {
        return [
            'nhan_vien_id'  => 'required',
            'ho_ten'        => ['required','string','min:2', 'max:50', "regex:/^[\p{L}\s'\-]+$/u"],
            'so_dien_thoai' => ['nullable','string','max:20', 'regex:/^0\d{9}$/'],
            'ngay_sinh'     => 'nullable|date_format:Y-m-d|before_or_equal:-15 years midnight|after_or_equal:-120 years midnight',
            'loai_hop_dong' => 'nullable|string|max:50',
            'muc_luong_gio' => 'nullable|numeric|gt:0',
            'role_tag_id'   => 'nullable|integer',
            'role'          => 'nullable|string',
            'trang_thai'    => 'nullable|string|max:30',
            'email'         => 'nullable|email|max:255',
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
            'nhan_vien_id.required'  => 'Mã nhân viên không hợp lệ.',
            'ho_ten.required'        => 'Họ và tên không được để trống.',
            'so_dien_thoai.required' => 'Số điện thoại không được để trống.',
            'muc_luong_gio.required' => 'Mức lương theo giờ không được để trống.',
            'muc_luong_gio.numeric'  => 'Mức lương phải là chữ số.',
            'email.email'            => 'Email không đúng định dạng.',
            'password.min'           => 'Mật khẩu phải có ít nhất 6 ký tự.',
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
