<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class Usuario extends Authenticatable
{
    protected $table = 'usuarios';

    public $timestamps = false;

    protected $hidden = ['password'];

    protected $casts = ['activo' => 'boolean', 'version_acceso' => 'integer'];

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function esOperador(): bool
    {
        return in_array($this->rol?->nombre, ['admin', 'empleado'], true);
    }

    public function puedeConsultarProductos(): bool
    {
        return $this->esOperador() || $this->rol?->nombre === 'cocinero';
    }

    public function puedePreparar(): bool
    {
        return $this->puedeConsultarProductos();
    }

    public function puedeAtenderMesas(): bool
    {
        return $this->esOperador() || $this->rol?->nombre === 'camarero';
    }

    public function esAdministrador(): bool
    {
        return $this->rol?->nombre === 'admin';
    }
}
