<div x-show="showUploadModal" x-cloak class="fixed inset-0 z-[999] flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm" style="display:none;">
    <div class="w-full max-w-lg bg-white rounded-3xl shadow-2xl p-8" @click.away="showUploadModal = false">
        <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-bold text-[#0F172A]">Upload Compliance Document</h3>
            <button type="button" @click="showUploadModal = false" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <form action="{{ route('documents.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="space-y-5">
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-xs font-semibold text-red-700">{{ collect($errors->all())->first() }}</div>
                @endif
                <div>
                    <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Document Name</label>
                    <input type="text" name="name" required placeholder="e.g. Drivers License, Medical Clearance" class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl focus:border-[#E569B6]">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Subject Type</label>
                        <select name="documentable_type" x-model="subjectType" @change="onSubjectTypeChange()" required class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl">
                            <option value="Client">Client</option>
                            <option value="Employee">Caregiver</option>
                        </select>
                    </div>
                    <div>
                        <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Subject</label>
                        <input type="hidden" name="documentable_id" :value="subjectId">
                        <div class="relative">
                            <input type="text" x-model="subjectQuery" @focus="showSubjectOptions = true" @input="subjectId = ''; showSubjectOptions = true" @click.away="showSubjectOptions = false" required placeholder="Search by name or ID" class="w-full p-3 bg-gray-50 border border-gray-100 rounded-xl">
                            <div x-show="showSubjectOptions" x-cloak class="absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-xl border border-gray-100 bg-white shadow-xl">
                                <template x-if="filteredSubjects.length === 0"><div class="px-3 py-2 text-xs text-gray-500">No matching records</div></template>
                                <template x-for="subject in filteredSubjects" :key="subjectType + '-' + subject.id">
                                    <button type="button" @click="selectSubject(subject)" class="w-full px-3 py-2 text-left hover:bg-gray-50">
                                        <div class="text-xs font-semibold text-[#0F172A]" x-text="subject.label"></div>
                                        <div class="text-[11px] text-gray-500" x-text="(subject.meta || '') + (subject.meta ? ' · ' : '') + 'ID #' + subject.id"></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
                <div>
                    <label class="block mb-2 text-xs font-bold text-gray-400 uppercase">Select File</label>
                    <div class="relative flex items-center justify-center p-8 border-2 border-dashed border-gray-100 rounded-2xl bg-gray-50 hover:border-[#E569B6] transition-all cursor-pointer">
                        <input type="file" name="file" required class="absolute inset-0 opacity-0 cursor-pointer">
                        <div class="text-center">
                            <svg class="w-10 h-10 mx-auto text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                            <p class="mt-2 text-xs text-gray-500">Drop file here or click to browse</p>
                        </div>
                    </div>
                </div>
                <div class="pt-2">
                    <button type="submit" class="w-full py-4 text-sm font-bold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A] transition-all uppercase tracking-widest">Securely Upload</button>
                </div>
            </div>
        </form>
    </div>
</div>
