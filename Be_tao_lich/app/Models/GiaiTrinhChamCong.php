<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiaiTrinhChamCong extends Model
{
    protected $table = 'giai_trinh_cham_congs';
    protected $primaryKey = 'giai_trinh_id';

    protected $fillable = [
        'phan_cong_ca_id', 'nhan_vien_id', 'loai', 'gio_vao_de_xuat', 'gio_ra_de_xuat', 'ly_do',
        'trang_thai', 'ly_do_tu_choi', 'ghi_chu_quan_ly', 'nguoi_duyet_id', 'thoi_gian_duyet',
    ];

    public function phanCongCa()
    {
        return $this->belongsTo(PhanCongCa::class, 'phan_cong_ca_id', 'phan_cong_ca_id');
    }

    public function nhanVien()
    {
        return $this->belongsTo(NhanVien::class, 'nhan_vien_id', 'nhan_vien_id');
    }
}
