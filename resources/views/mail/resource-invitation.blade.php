<!doctype html>
<html lang="es">
<body>
    <h1>{{ $isCatalog ? 'Catálogo compartido desde' : ($isWork ? 'Obra compartida desde' : 'Documento compartido desde') }} {{ $workspaceName }}</h1>
    <p>Abre el enlace e inicia sesión o crea una cuenta con este mismo correo y verifícalo.</p>
    <p><a href="{{ $claimUrl }}">Revisar invitación</a></p>
    <p>El acceso vence el {{ $expiresAt }} (UTC), incluso si aceptas más tarde.</p>
    <p>{{ $isWork ? 'El acceso corresponde al borrador actual del registro, que puede cambiar mientras el acceso esté vigente.' : 'Revisarás la versión y el acceso antes de aceptar.' }} La invitación no te incorpora al equipo ni concede derechos musicales o facultad para firmar.</p>
</body>
</html>
