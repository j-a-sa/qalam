<div style="padding:.65rem 1rem;border-radius:.6rem;background:rgba(243,167,58,.12);color:rgb(146,84,8);font-size:.9rem">
    {{ auth()->user()?->isDemoAdmin() ? __('admin.demo.banner_admin') : __('admin.demo.banner') }}
</div>
