<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LichLamViec extends Model
{
    use HasFactory;

    protected $table = 'lich_lam_viecs';
    protected $primaryKey = 'lich_id';

    public $timestamps = true;

    protected $fillable = [
        'tu_ngay',
        'den_ngay',
        'phien_ban',
        'trang_thai',
        'tao_boi',
    ];

    /**
     * Khi nhiều bản lịch cùng phủ một ngày: ưu tiên bản ĐÃ CÓ phân công, rồi bản khoảng ngày hẹp nhất (đúng 1 tuần),
     * rồi mới đến phiên bản cao nhất. Tránh bản trống/thừa che mất lịch thật.
     */
    public function scopeUuTien($q)
    {
        return $q->orderByRaw('(select count(*) from phan_cong_cas p where p.lich_id = lich_lam_viecs.lich_id) > 0 desc')
            ->orderByRaw('datediff(den_ngay, tu_ngay) asc')
            ->orderByDesc('phien_ban');
    }

    public function phanCongCas()
    {
        return $this->hasMany(PhanCongCa::class, 'lich_id', 'lich_id');
    }
}
