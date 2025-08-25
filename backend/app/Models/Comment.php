<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Comment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'content',
        'commentable_id',
        'commentable_type',
        'parent_id'
    ];

    // 🧑 Quan hệ người dùng
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // 🧵 Quan hệ trả lời cấp trực tiếp (1 cấp)
    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    // 🔁 Quan hệ phản hồi đệ quy nhiều cấp (vô hạn cấp)
    public function repliesRecursive()
    {
        return $this->hasMany(Comment::class, 'parent_id')
                    ->with('repliesRecursive', 'user');
    }

    // 📦 Morph - liên kết với mọi đối tượng (course, lesson, etc.)
    public function commentable()
    {
        return $this->morphTo();
    }

    // 🔗 Quan hệ tới bình luận cha
    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    // ✅ Tự động trả repliesRecursive thành replies khi JSON trả về
    protected $appends = ['replies'];
    protected $hidden = ['repliesRecursive'];

    public function getRepliesAttribute()
    {
        return $this->repliesRecursive;
    }
}
