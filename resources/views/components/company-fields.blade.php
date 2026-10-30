@props(['entity','idPrefix'=>'field','useOld'=>true])
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="name" label="Nombre de la empresa" :value="$entity->name" required maxlength="200" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="industry" label="Industria" :value="$entity->industry" maxlength="200" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="website" label="Sitio web" inputmode="url" data-company-website :value="$entity->website" placeholder="www.empresa.com" maxlength="255" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="contact_name" label="Nombre de contacto" :value="$entity->contact_name" maxlength="200" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="email" label="Correo de contacto" type="email" :value="$entity->email" maxlength="255" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="phone" label="Teléfono" type="tel" :value="$entity->phone" maxlength="80" />
    <x-field :id-prefix="$idPrefix" :use-old="$useOld" name="status" label="Estado" type="select" :value="$entity->status" :options="\App\Models\Company::STATUSES" />
    <label class="m-check"><input type="hidden" name="is_favorite" value="0"><input type="checkbox" name="is_favorite" value="1" @checked($useOld?old('is_favorite',$entity->is_favorite):$entity->is_favorite)>Marcar como favorita</label>
