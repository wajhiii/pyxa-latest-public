@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Tutorial Videos'))
@section('titlebar_actions', '')

@section('content')
<div class="py-10">
    <div class="flex flex-col gap-14">

        <div class="w-full">
            <h2 class="mb-5">{{ __('Tutorial Videos') }}:</h2>
         
            <div class="grid scroll-mt-28 grid-cols-1 gap-6 md:grid-cols-1 lg:grid-cols-2">

                {{-- Dashboard --}}
                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Dashboard</p>
                    <iframe width="100%" height="300" src="https://www.youtube.com/embed/bIDGHvjNXL8?si=9OI7_-9_Ng1Fyy6b" title="Dashboard" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                {{-- AI Chat --}}
                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI Chat</p>
                    <iframe width="100%" height="300" src="https://www.youtube.com/embed/jbLu57JQlzA?si=_bH-zoh31K6-UDek" title="AI Chat" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                {{-- Voice Suite --}}
                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Voice Suite</p>
                    <iframe width="100%" height="300" src="https://www.youtube.com/embed/IEIXm5e8J_U?si=pHojkZQdDhKtZ3qm" title="Voice Suite" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                {{-- Video Suite --}}
                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Video Suite</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/tknHjJoIct8?si=OdVorz74dOXrfbz6" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Image Suite</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/VRFLZTA2xj0?si=XDDpIPkiBXhnoCQ4" title="AI Image Generator" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI Article Wizard</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/o4az8ub-G_I?si=rHg_2PCaGVMMQL-R" title="AI Article Wizard" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                 <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI Editor</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/cEP5mwgnBM0?si=rRh6_TVm0jWTLNoM" title="AI Editor" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>


                 <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Vision AI & Chat Image</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/w2rdmjMcTVs?si=E97vkdA1h48eyd8b" title="Vision AI & Chat Image" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                  <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI Code Generator</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/Ems9a9SYxOE?si=c1cUOyRGEpTrvbzv" title="AI Code Generator" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>


                  <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI ReWriter</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/SgIq2joSbAQ?si=VzRssJsMcM94JOXh" title="AI ReWriter" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                  <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI Writer</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/jPsNoiRVRiQ?si=t5EApAmYVMg5arNA" title="AI Writer" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                  <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI RSS</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/yOjLjkjYyYo?si=eFeXDMqsJYBm1Kc7" title="AI RSS" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>

                 <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">Brand Voice</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/eVBBh2o-KcQ?si=onIhVbgq3diLUv4T" title="Brand Voice" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>
                 <div class="w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-3">
                    <p class="text-base font-bold mb-2">AI YouTube</p>
                   <iframe width="100%" height="300" src="https://www.youtube.com/embed/22Xm_uHsYsY?si=uUmoqQkDicNDoAeK" title="AI YouTube" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                </div>


            </div>
        </div>
    </div>
</div>
@endsection