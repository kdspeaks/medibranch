 <?php
 
 use App\Livewire\Actions\Logout;
 use Livewire\Volt\Component;
 
 new class extends Component {
     /**
      * Log the current user out of the application.
      */
     public function logout(Logout $logout): void
     {
         $logout();
 
         $this->redirect(route('login'), navigate: true);
     }
 }; ?>
 <nav class="fixed z-30 w-full border-b bg-surface border-border dark:bg-surface-dark dark:border-border-dark">
     <div class="px-3 py-3 lg:px-5 lg:pl-3">
         <div class="flex items-center justify-between">
             <div class="flex items-center justify-start">
                 <button x-on:click="showSidebar = !showSidebar" aria-expanded="true" aria-controls="sidebar"
                     class="hidden p-2 mr-3 text-text rounded-sm cursor-pointer lg:inline hover:text-text hover:bg-surface focus:ring-2 focus:ring-border dark:text-text-dark dark:hover:text-text-dark dark:hover:bg-surface-dark dark:focus:ring-border-dark">
                     <x-icon name="heroicon-o-bars-3-bottom-right" class="w-6 h-6" />
                 </button>

                 <button aria-expanded="true" aria-controls="sidebar"
                     class="p-2 mr-2 text-text rounded-sm cursor-pointer lg:hidden hover:text-text hover:bg-surface focus:bg-surface focus:ring-2 focus:ring-border dark:text-text-dark dark:hover:text-text-dark dark:hover:bg-surface-dark dark:focus:bg-surface-dark dark:focus:ring-border-dark">

                     <x-icon name="heroicon-o-bars-3-bottom-right" x-on:click="showSidebar = !showSidebar" class="w-6 h-6" />
                     {{-- <x-icon name="heroicon-o-x-mark" x-on:click="showSidebar = false" class="hidden w-6 h-6" /> --}}
                 </button>

                 <a href="{{route('dashboard')}}" wire:navigate class="flex mr-14 flex-col relative">
                     <div class="flex">
                         <img src="{{ asset('images/logo.svg') }}" class="h-8 mr-3" alt="Logo" />
                         <span class="self-center text-2xl font-semibold whitespace-nowrap dark:text-white"
                             x-data="{ siteName: @js((string) setting('site_name')) }" x-init="window.addEventListener('site-name-updated', e => {
                                 siteName = e.detail.site_name;
                             })"
                             x-text="siteName"></span>
                     </div>
                 </a>

             </div>
             <div class="flex items-center">
                 <!-- Live Clock -->
                 <div class="hidden md:flex items-center px-3 py-1 mr-2 rounded-lg bg-surface-dark/5 dark:bg-surface/10 border border-border dark:border-border-dark" x-data="{
                     time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }),
                     init() {
                         setInterval(() => {
                             this.time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                         }, 1000);
                     }
                 }">
                     <x-icon name="heroicon-o-clock" class="w-4 h-4 mr-2 text-primary dark:text-primary-dark" />
                     <span x-text="time" class="text-sm font-medium font-mono text-text dark:text-text-dark tabular-nums tracking-tight"></span>
                 </div>

                 <x-ui.theme-toggle class="ml-3" />

                 @can('manage-pos')
                 <a href="{{ route('pos') }}" wire:navigate class="hidden md:flex items-center ml-3 px-3 py-1.5 text-sm font-medium text-white bg-primary hover:bg-primary/90 dark:bg-primary-dark dark:hover:bg-primary-dark/90 rounded-lg shadow-sm transition-all duration-200 focus:ring-4 focus:ring-primary/30">
                     <x-heroicon-o-shopping-cart class="w-4 h-4 mr-1.5" />
                     {{ __('messages.pos') ?? 'POS' }}
                 </a>
                 @endcan

                 <div class="ml-3">
                     <div>
                         @php
                             $colors = [
                                 'bg-red-500',
                                 'bg-green-500',
                                 'bg-blue-500',
                                 'bg-yellow-500',
                                 'bg-indigo-500',
                                 'bg-purple-500',
                                 'bg-pink-500',
                                 'bg-teal-500',
                                 'bg-amber-500',
                                 'bg-lime-500',
                                 'bg-cyan-500',
                             ];
                         @endphp

                          <div x-data="avatarComponent(@js(auth()->user()->name), @js($colors))" x-on:profile-updated.window="update($event.detail.name)">
                             <div class="flex items-center relative" x-data="{ open: false }" @click.outside="open = false">
                                 <button type="button"
                                     @click="open = !open"
                                     class="flex items-center justify-center w-8 h-8 text-sm text-white rounded-full focus:ring-4 focus:ring-primary/30 dark:focus:ring-primary/50"
                                     :class="bgColor" id="user-menu-button-2" :aria-expanded="open.toString()">
                                     <span class="sr-only">Open user menu</span>
                                     <span x-text="initials"></span>
                                 </button>
    
                                 <div x-show="open"
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="transform opacity-0 scale-95"
                                     x-transition:enter-end="transform opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="transform opacity-100 scale-100"
                                     x-transition:leave-end="transform opacity-0 scale-95"
                                     style="display: none;"
                                     class="absolute right-0 top-10 z-50 my-4 text-base list-none bg-surface divide-y divide-border rounded-sm shadow-sm dark:bg-surface-dark dark:divide-border-dark w-48"
                                     id="dropdown-2">
                                     <div class="px-4 py-3" role="none">
                                         <p class="text-sm text-text dark:text-text-dark" role="none">
                                             <span x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name"
                                                 x-on:profile-updated.window="name = $event.detail.name"></span>
                                         </p>
                                         <p class="text-sm font-medium text-text/80 truncate dark:text-text-dark/80" role="none">
                                             <span x-data="{{ json_encode(['email' => auth()->user()->email]) }}" x-text="email"
                                                 x-on:profile-updated.window="email = $event.detail.email"></span>
                                         </p>
                                         @foreach (auth()->user()->getRoleNames() as $role)
                                             <span
                                                 class="inline-flex items-center px-2 py-0.5 rounded-sm text-xs font-medium bg-primary/10 text-primary dark:bg-primary-dark/10 dark:text-primary-dark mr-1">
                                                 {{ $role }}
                                             </span>
                                         @endforeach
                                     </div>
                                     <ul class="py-1" role="none">
                                         <li>
                                             <a href="{{ route('dashboard') }}"
                                                 class="block px-4 py-2 text-sm text-text/80 hover:bg-surface-dark/10 dark:text-text-dark/80 dark:hover:bg-surface/10 dark:hover:text-text-dark"
                                                 role="menuitem">{{ __('messages.dashboard') }}</a>
                                         </li>
                                         <li>
                                             <a href="{{ route('profile') }}" wire:navigate
                                                 class="block px-4 py-2 text-sm text-text/80 hover:bg-surface-dark/10 dark:text-text-dark/80 dark:hover:bg-surface/10 dark:hover:text-text-dark"
                                                 role="menuitem">{{ __('messages.profile') }}</a>
                                         </li>
                                         <li>
                                             <a wire:click="logout"
                                                 class="block cursor-pointer px-4 py-2 text-sm text-text/80 hover:bg-surface-dark/10 dark:text-text-dark/80 dark:hover:bg-surface/10 dark:hover:text-text-dark"
                                                 role="menuitem">{{ __('messages.sign_out') }}</a>
                                         </li>
                                     </ul>
                                 </div>
                             </div>
                         </div>

                 </div>
             </div>
         </div>
     </div>
 </nav>
