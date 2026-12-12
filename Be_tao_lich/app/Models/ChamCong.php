<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ChamCong extends Model
{
    use HasFactory;

    protected $table = 'cham_congs';

    protected $primaryKey = 'cham_cong_id';

    public $timestamps = true;

    protected $fillable = [
        'phan_cong_ca_id',
        'gio_vao',
        'gio_ra',
        'vi_tri_vao',
        'vi_tri_ra',
        'trang_thai',
        'anh_vao',
        'khoang_cach_vao',
        'khoang_cach_ra',
        'do_chinh_xac_vao',
        'do_chinh_xac_ra',
        'device_id_vao',
        'device_id_ra',
        'gian_lan',
        'ly_do_gian_lan',
        'nguoi_danh_dau_gian_lan_id',
        'thoi_gian_danh_dau_gian_lan',
        'gio_vao_goc',
        'gio_ra_goc',
        'trang_thai_goc',
    ];

    protected $casts = [
        'gian_lan' => 'boolean',
    ];

    /**
     * Ca phân công gắn với bản ghi chấm công.
     */
    public function phanCongCa()
    {
        return $this->belongsTo(PhanCongCa::class, 'phan_cong_ca_id', 'phan_cong_ca_id');
    }

    /**
     * Danh sách lịch sử chỉnh sửa của bản ghi chấm công.
     */
    public function dieuChinhs()
    {
        return $this->hasMany(ChamCongDieuChinh::class, 'cham_cong_id', 'cham_cong_id');
    }
}
