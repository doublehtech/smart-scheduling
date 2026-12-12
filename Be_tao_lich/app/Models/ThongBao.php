<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThongBao extends Model
{
    protected $table = 'thong_baos';
    protected $primaryKey = 'thong_bao_id';

    protected $fillable = [
        'tai_khoan_id', 'tieu_de', 'noi_dung', 'loai', 'duong_dan',
        'da_doc', 'doc_luc', 'da_gui_mail', 'khoa_nhac',
    ];

    protected $casts = [
        'da_doc' => 'boolean',
        'da_gui_mail' => 'boolean',
        'doc_luc' => 'datetime',
    ];

    public function taiKhoan()
    {
        return $this->belongsTo(TaiKhoan::class, 'tai_khoan_id', 'tai_khoan_id');
    }
}
