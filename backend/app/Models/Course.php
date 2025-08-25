<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;


class Course extends Model
{
    use HasFactory;
    protected $table = 'courses'; 
    // Các cột có thể mass-assign
    protected $fillable = [
        'title',
        'description',
        'teacher_id',
        'category_id',
        'level',
        'video_url',
        'course_details',
        'price',
        'sale_price',     // ➕ thêm vào đây
        'sale_start',     // ➕ thêm vào đây
        'sale_end',       // ➕ thêm vào đây
        'duration',
        'status',
        'slug',
        'target_score',
        'purpose',
    ];
    
    protected $primaryKey = 'id'; // ✅ thêm dòng này


    // Mối quan hệ với giáo viên (1 khóa học có 1 giáo viên)
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id', 'id');
    }
    
    // Mối quan hệ với thể loại (1 khóa học thuộc 1 thể loại)
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // Mối quan hệ với bài học (1 khóa học có nhiều bài học)
    public function lessons()
{
    return $this->belongsToMany(Lesson::class, 'course_lesson_links', 'course_id', 'lesson_id');
}

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    // // Tạo URL slug từ title (tuỳ chỉnh)
    // public function setSlugAttribute($value)
    // {
    //     $this->attributes['slug'] = Str::slug($this->title);
    // }
    
    // App\Models\Course.php

public function getIsOnSaleAttribute()
{
    $now = now();
    return $this->sale_price && $this->sale_start && $this->sale_end &&
           $now->between($this->sale_start, $this->sale_end);
}

public function getFinalPriceAttribute()
{
    return $this->is_on_sale ? $this->sale_price : $this->price;
}

public function getDiscountPercentAttribute()
{
    if (!$this->is_on_sale || !$this->price || !$this->sale_price) return null;
    return round(100 - ($this->sale_price / $this->price) * 100);
}

}
