<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Model lưu lịch sử điều chỉnh chấm công do Quản lý thực hiện.
 */
class ChamCongDieuChinh extends Model
{
    use HasFactory;

    protected $table = 'cham_cong_dieu_chinhs';

    protected $primaryKey = 'dieu_chinh_id';

    public $timestamps = true;

    protected $fillable = [
        'cham_cong_id',
        'phan_cong_ca_id',
        'nguoi_chinh_id',
        'gio_vao_cu',
        'gio_ra_cu',
        'gio_vao_moi',
        'gio_ra_moi',
        'ly_do',
        'thoi_diem_chinh',
    ];

    /**
     * Bản ghi chấm công liên quan.
     */
    public function chamCong()
    {
        return $this->belongsTo(ChamCong::class, 'cham_cong_id', 'cham_cong_id');
    }

    /**
     * Phân công ca được điều chỉnh.
     */
    public function phanCongCa()
    {
        return $this->belongsTo(PhanCongCa::class, 'phan_cong_ca_id', 'phan_cong_ca_id');
    }

    /**
     * Tài khoản Quản lý thực hiện chỉnh sửa.
     */
    public function nguoiChinh()
    {
        return $this->belongsTo(TaiKhoan::class, 'nguoi_chinh_id', 'tai_khoan_id');
    }
}
