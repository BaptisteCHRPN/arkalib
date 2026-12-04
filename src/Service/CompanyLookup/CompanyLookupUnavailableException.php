<?php

namespace App\Service\CompanyLookup;

/**
 * La source n'a pas pu répondre : réseau coupé, délai dépassé, trop
 * d'appels (429), erreur du serveur (5xx) ou réponse illisible.
 *
 * À distinguer d'un numéro inconnu, qui n'est pas une panne et donne null.
 * La route de recherche la transforme en réponse 503, avec un message
 * invitant à réessayer.
 *
 * Le message est destiné aux journaux, pas à l'utilisateur : il peut
 * contenir des détails techniques. L'exception d'origine (celle du client
 * HTTP) est conservée dans getPrevious().
 */
final class CompanyLookupUnavailableException extends \RuntimeException
{
}
