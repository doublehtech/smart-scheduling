<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class YeuCauNghi extends Model
{
    use HasFactory;

    protected $table = 'yeu_cau_nghis';
    protected $primaryKey = 'yeu_cau_nghi_id';

    public $timestamps = true;

    protected $fillable = [
        'nhan_vien_id',
        'tu_ngay',
        'den_ngay',
        'ly_do',
        'trang_thai',
        'nguoi_duyet_id',
        'thoi_gian_duyet',
    ];

    public function nhanVien()
    {
        return $this->belongsTo(NhanVien::class, 'nhan_vien_id', 'nhan_vien_id');
    }

    public function nguoiDuyet()
    {
        return $this->belongsTo(NhanVien::class, 'nguoi_duyet_id', 'nhan_vien_id');
    }

    /**
     * Định dạng mã đơn xin nghỉ chuẩn LV-xxx
     */
    public function getMaYeuCauAttribute(): string
    {
        return 'LV-' . str_pad($this->yeu_cau_nghi_id, 3, '0', STR_PAD_LEFT);
    }
}
