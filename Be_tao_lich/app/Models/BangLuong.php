<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BangLuong extends Model
{
    use HasFactory;

    protected $table = 'bang_luongs';
    protected $primaryKey = 'bang_luong_id';

    public $timestamps = true;

    protected $fillable = [
        'nhan_vien_id',
        'tu_ngay',
        'den_ngay',
        'tong_gio_lam',
        'muc_luong_gio',
        'luong_thuong',
        'gio_le',
        'tien_le',
        'thuong_ca_mo',
        'tong_tien',
        'trang_thai',
        'nguoi_chot_id',
        'thoi_gian_chot',
        'ky_luong',
        'snapshot_data',
    ];

    protected $casts = [
        'tu_ngay' => 'date',
        'den_ngay' => 'date',
        'tong_gio_lam' => 'float',
        'muc_luong_gio' => 'float',
        'luong_thuong' => 'float',
        'gio_le' => 'float',
        'tien_le' => 'float',
        'thuong_ca_mo' => 'float',
        'tong_tien' => 'float',
        'thoi_gian_chot' => 'datetime',
        'snapshot_data' => 'array',
    ];

    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'nhan_vien_id', 'nhan_vien_id');
    }

    public function nguoiChot(): BelongsTo
    {
        return $this->belongsTo(TaiKhoan::class, 'nguoi_chot_id', 'tai_khoan_id');
    }
}
